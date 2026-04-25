#!/usr/bin/env python3
import argparse
import json
import math
import sys
import time
from pathlib import Path


def fail(message: str) -> None:
    print(json.dumps({"error": message}, ensure_ascii=False))
    sys.exit(1)


try:
    import numpy as np
except Exception as exc:  # pragma: no cover - import guard
    fail(f"numpy belum tersedia: {exc}")

try:
    from PIL import Image
except Exception as exc:  # pragma: no cover - import guard
    fail(f"Pillow belum tersedia: {exc}")


def is_keras_model(model_path: Path) -> bool:
    return model_path.suffix.lower() in {".keras", ".h5", ".hdf5"}


def load_keras_model(model_path: Path):
    try:
        import tensorflow as tf
        from tensorflow import keras
    except Exception as exc:  # pragma: no cover - import guard
        fail(f"TensorFlow/Keras belum tersedia untuk memuat model .keras: {exc}")

    @keras.utils.register_keras_serializable(package="tongue")
    class TongueSpecificAugmentation(keras.layers.Layer):
        def __init__(
            self,
            brightness_delta=18.0,
            saturation_lower=0.85,
            saturation_upper=1.20,
            noise_stddev=4.0,
            blur_prob=0.30,
            **kwargs,
        ):
            super().__init__(**kwargs)
            self.brightness_delta = brightness_delta
            self.saturation_lower = saturation_lower
            self.saturation_upper = saturation_upper
            self.noise_stddev = noise_stddev
            self.blur_prob = blur_prob

        def get_config(self):
            config = super().get_config()
            config.update(
                {
                    "brightness_delta": self.brightness_delta,
                    "saturation_lower": self.saturation_lower,
                    "saturation_upper": self.saturation_upper,
                    "noise_stddev": self.noise_stddev,
                    "blur_prob": self.blur_prob,
                }
            )
            return config

        def call(self, images, training=None):
            # During inference this augmentation layer should be effectively pass-through.
            return images

    try:
        model = keras.models.load_model(
            str(model_path),
            compile=False,
            custom_objects={"TongueSpecificAugmentation": TongueSpecificAugmentation},
        )
    except Exception as exc:
        fail(f"Gagal memuat model Keras: {type(exc).__name__}: {exc}")

    return model


def get_interpreter_class():
    errors: list[str] = []

    try:
        from tflite_runtime.interpreter import Interpreter as TfliteInterpreter

        return TfliteInterpreter, "tflite_runtime"
    except Exception as exc:
        errors.append(f"tflite_runtime: {type(exc).__name__}: {exc}")

    try:
        import tensorflow as tf

        tf_lite = getattr(tf, "lite", None)
        tf_interpreter = getattr(tf_lite, "Interpreter", None) if tf_lite is not None else None
        if tf_interpreter is not None:
            return tf_interpreter, "tensorflow"

        errors.append("tensorflow: tf.lite.Interpreter tidak tersedia")
    except Exception as exc:
        errors.append(f"tensorflow: {type(exc).__name__}: {exc}")

    try:
        from tensorflow.lite.python.interpreter import Interpreter as TfPythonInterpreter

        return TfPythonInterpreter, "tensorflow"
    except Exception as exc:
        errors.append(f"tensorflow.lite.python.interpreter: {type(exc).__name__}: {exc}")

    detail = " | ".join(errors) if errors else "detail tidak tersedia"
    fail(
        "Interpreter TFLite tidak ditemukan. Install salah satu: "
        "`pip install tflite-runtime` atau `pip install tensorflow`. "
        f"Detail: {detail}"
    )


def canonical_label(label: str) -> str:
    value = label.strip().lower().replace("-", "_").replace(" ", "_")
    if value in {"diabetes", "diabetic", "positive", "positif"}:
        return "diabetes"
    if value in {"non_diabetes", "nondiabetes", "normal", "negative", "negatif", "healthy"}:
        return "non_diabetes"
    return value


def load_labels(path: str | None) -> list[str]:
    if not path:
        return ["diabetes", "non_diabetes"]

    file_path = Path(path)
    if not file_path.is_file():
        return ["diabetes", "non_diabetes"]

    labels = [canonical_label(line) for line in file_path.read_text(encoding="utf-8").splitlines() if line.strip()]
    if not labels:
        return ["diabetes", "non_diabetes"]

    return labels


def softmax(values: np.ndarray) -> np.ndarray:
    shifted = values - np.max(values)
    exp_values = np.exp(shifted)
    total = np.sum(exp_values)
    if total == 0:
        return np.ones_like(values) / len(values)
    return exp_values / total


def normalize_probabilities(output: np.ndarray) -> np.ndarray:
    flat = output.astype(np.float32).flatten()
    if flat.size == 0:
        fail("Output model kosong.")

    if flat.size == 1:
        value = float(flat[0])
        if value < 0.0 or value > 1.0:
            value = 1.0 / (1.0 + math.exp(-value))
        value = max(0.0, min(1.0, value))
        return np.array([value, 1.0 - value], dtype=np.float32)

    if np.any(flat < 0.0) or np.any(flat > 1.0) or not np.isclose(np.sum(flat), 1.0, atol=0.08):
        return softmax(flat)

    total = float(np.sum(flat))
    if total <= 0:
        return np.ones_like(flat) / len(flat)

    return flat / total


def get_resample_filter():
    if hasattr(Image, "Resampling"):
        return Image.Resampling.BILINEAR
    return Image.BILINEAR


def preprocess_image(image_path: str, input_details: dict) -> np.ndarray:
    shape = input_details.get("shape", [])
    if len(shape) >= 3:
        target_h = int(shape[1]) if len(shape) > 1 and int(shape[1]) > 0 else 180
        target_w = int(shape[2]) if len(shape) > 2 and int(shape[2]) > 0 else 180
        channels = int(shape[3]) if len(shape) > 3 and int(shape[3]) > 0 else 3
    else:
        target_h, target_w, channels = 180, 180, 3

    img = Image.open(image_path).convert("RGB")
    img = img.resize((target_w, target_h), resample=get_resample_filter())

    arr = np.asarray(img, dtype=np.float32)
    if channels == 1:
        arr = np.mean(arr, axis=2, keepdims=True)

    input_dtype = input_details.get("dtype", np.float32)
    quantization = input_details.get("quantization", (0.0, 0))
    scale = float(quantization[0] if quantization else 0.0)
    zero_point = int(quantization[1] if quantization else 0)

    if input_dtype == np.float32:
        arr = arr / 255.0
    elif np.issubdtype(input_dtype, np.integer):
        if scale > 0:
            real = arr / 255.0
            q = np.round(real / scale + zero_point)
        else:
            q = np.round(arr)
        info = np.iinfo(input_dtype)
        arr = np.clip(q, info.min, info.max).astype(input_dtype)
    else:
        arr = arr.astype(input_dtype)

    if len(shape) == 4:
        arr = np.expand_dims(arr, axis=0)

    return arr


def preprocess_image_for_keras(image_path: str, input_shape) -> np.ndarray:
    if isinstance(input_shape, list) and input_shape:
        input_shape = input_shape[0]

    if isinstance(input_shape, tuple) and len(input_shape) >= 3:
        target_h = int(input_shape[1]) if input_shape[1] not in (None, 0) else 380
        target_w = int(input_shape[2]) if input_shape[2] not in (None, 0) else 380
    else:
        target_h, target_w = 380, 380

    img = Image.open(image_path).convert("RGB")
    img = img.resize((target_w, target_h), resample=get_resample_filter())

    arr = np.asarray(img, dtype=np.float32)
    arr = np.expand_dims(arr, axis=0)

    return arr


def build_probability_map(probs: np.ndarray, labels: list[str]) -> dict[str, float]:
    mapped: dict[str, float] = {}
    if probs.size > len(labels):
        labels = labels + [f"label_{idx}" for idx in range(len(labels), probs.size)]

    for idx, prob in enumerate(probs):
        label = labels[idx] if idx < len(labels) else f"label_{idx}"
        key = canonical_label(label)
        value = float(max(0.0, min(1.0, prob)))
        mapped[key] = max(mapped.get(key, 0.0), value)

    if "diabetes" not in mapped and "non_diabetes" in mapped:
        mapped["diabetes"] = max(0.0, min(1.0, 1.0 - mapped["non_diabetes"]))
    if "non_diabetes" not in mapped and "diabetes" in mapped:
        mapped["non_diabetes"] = max(0.0, min(1.0, 1.0 - mapped["diabetes"]))

    if "diabetes" not in mapped and "non_diabetes" not in mapped:
        mapped["diabetes"] = float(probs[0]) if probs.size else 0.5
        mapped["non_diabetes"] = 1.0 - mapped["diabetes"]

    total = mapped.get("diabetes", 0.0) + mapped.get("non_diabetes", 0.0)
    if total > 0:
        mapped["diabetes"] = mapped.get("diabetes", 0.0) / total
        mapped["non_diabetes"] = mapped.get("non_diabetes", 0.0) / total

    return {
        "diabetes": round(mapped.get("diabetes", 0.5), 6),
        "non_diabetes": round(mapped.get("non_diabetes", 0.5), 6),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Run TFLite inference for diabetes detection.")
    parser.add_argument("--image", required=True, help="Absolute path to input image")
    parser.add_argument("--model", required=True, help="Absolute path to .tflite model")
    parser.add_argument("--labels", default="", help="Optional labels file path")
    args = parser.parse_args()

    image_path = Path(args.image)
    model_path = Path(args.model)

    if not image_path.is_file():
        fail(f"File gambar tidak ditemukan: {image_path}")
    if not model_path.is_file():
        fail(f"File model tidak ditemukan: {model_path}")

    labels = load_labels(args.labels)

    if is_keras_model(model_path):
        model = load_keras_model(model_path)
        input_tensor = preprocess_image_for_keras(str(image_path), model.input_shape)

        start = time.perf_counter()
        output_tensor = model.predict(input_tensor, verbose=0)
        elapsed_ms = (time.perf_counter() - start) * 1000.0
        backend = "keras"
    else:
        Interpreter, backend = get_interpreter_class()
        interpreter = Interpreter(model_path=str(model_path))
        interpreter.allocate_tensors()

        input_details = interpreter.get_input_details()
        output_details = interpreter.get_output_details()

        if not input_details or not output_details:
            fail("Detail tensor input/output model tidak tersedia.")

        input_tensor = preprocess_image(str(image_path), input_details[0])

        start = time.perf_counter()
        interpreter.set_tensor(input_details[0]["index"], input_tensor)
        interpreter.invoke()
        output_tensor = interpreter.get_tensor(output_details[0]["index"])
        elapsed_ms = (time.perf_counter() - start) * 1000.0

    probabilities = normalize_probabilities(np.asarray(output_tensor))
    probability_map = build_probability_map(probabilities, labels)

    class_name = "diabetes" if probability_map["diabetes"] >= probability_map["non_diabetes"] else "non_diabetes"
    confidence = probability_map[class_name]

    print(
        json.dumps(
            {
                "class_name": class_name,
                "confidence": round(float(confidence), 6),
                "all_probabilities": probability_map,
                "backend": backend,
                "inference_ms": round(float(elapsed_ms), 3),
            },
            ensure_ascii=False,
        )
    )


if __name__ == "__main__":
    main()

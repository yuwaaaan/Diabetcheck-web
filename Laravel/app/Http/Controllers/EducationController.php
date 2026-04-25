<?php

namespace App\Http\Controllers;

use App\Services\EducationContentService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EducationController extends Controller
{
    public function __construct(private readonly EducationContentService $educationService)
    {
    }

    public function index(Request $request): View
    {
        $forceRefresh = $request->boolean('refresh');
        $allArticles = collect($this->educationService->getArticles($forceRefresh));

        $perPage = 12;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pagedArticles = new LengthAwarePaginator(
            $allArticles->forPage($page, $perPage)->values(),
            $allArticles->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->except(['page', 'refresh']),
            ]
        );

        return view('education.index', [
            'articles' => $pagedArticles,
            'articleCount' => $allArticles->count(),
            'isRefreshed' => $forceRefresh,
        ]);
    }

    public function show(string $slug): View
    {
        $article = $this->educationService->findBySlug($slug);
        abort_if(! $article, 404);

        return view('education.show', [
            'article' => $article,
        ]);
    }
}

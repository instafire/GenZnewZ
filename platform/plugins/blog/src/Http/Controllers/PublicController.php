<?php

namespace Botble\Blog\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Blog\Models\Category;
use Botble\Blog\Repositories\Interfaces\PostInterface;
use Botble\SeoHelper\Facades\SeoHelper;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicController extends BaseController
{
    public function getSearch(Request $request, PostInterface $postRepository)
    {
        $rawQuery = $request->query('q');
        $query = is_string($rawQuery) ? Str::limit(Str::squish($rawQuery), 80, '') : '';

        $rawTopic = $request->query('topic');
        $topic = is_string($rawTopic) ? Str::limit(trim($rawTopic), 120, '') : '';
        $sort = $request->query('sort') === 'popular' ? 'popular' : 'recent';

        $topics = Category::query()
            ->wherePublished()
            ->whereHas('slugable', fn ($slug) => $slug->where('key', '!=', ''))
            ->with('slugable')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $selectedTopic = $topic === '' ? null : $topics->first(fn (Category $category) => $category->slugable->key === $topic);

        $posts = $postRepository->getArchiveSearch(
            $query,
            $selectedTopic?->getKey(),
            $sort,
            max(1, min(24, (int) theme_option('number_of_posts_in_a_category', 12)))
        );
        // Preserve only accepted parameters. Applying the form always starts over
        // at page one; paginator links retain the exact active search.
        $filters = array_filter([
            'q' => $query,
            'topic' => $selectedTopic?->slugable->key,
            'sort' => $sort === 'popular' ? $sort : null,
        ], fn ($value) => $value !== null && $value !== '');
        $posts->appends($filters);

        $title = $query !== '' ? __('Search: :query', compact('query')) : __('Search the archive');
        SeoHelper::setTitle($title)
            ->setDescription(__('Search the GenZ NewZ story archive by keyword or topic.'));

        Theme::breadcrumb()->add(__('Search the archive'), route('public.search'));

        return Theme::scope('search', compact('posts', 'query', 'topics', 'selectedTopic', 'sort', 'filters') + [
            'unavailableTopic' => $topic !== '' && ! $selectedTopic,
        ])->render();
    }
}

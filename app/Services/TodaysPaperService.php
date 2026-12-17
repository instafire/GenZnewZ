<?php

namespace App\Services;

use Botble\Author\Models\Author;
use Botble\Blog\Models\Post;

class TodaysPaperService
{
    private const DESKS = [
        'world' => [
            'title' => 'World News',
            'topics' => ['The World', 'World', 'World News', 'War'],
            'limit' => 5,
        ],
        'technology' => [
            'title' => 'Tech, Science & AI',
            'topics' => ['AI News', 'Tech & Games', 'Science', 'Latest Gadgets'],
            'limit' => 3,
        ],
        'culture' => [
            'title' => 'Culture & Lifestyle',
            'topics' => [
                'Culture', 'Fashion', 'Life Hacks', 'Music', 'Movies', 'Streetwear',
                'Anime & Animation', 'Aesthetics', 'Celebrity', 'Mind & Body',
                'Travel', 'Cooking', 'Productivity', 'Internet Famous',
            ],
            'limit' => 3,
        ],
    ];

    public function edition(): array
    {
        // The first twenty, including older posts on quiet days. The timestamp
        // on each item distinguishes an older story from today's reporting.
        $stories = Post::query()
            ->select(['id', 'name', 'description', 'author_id', 'author_type', 'created_at'])
            ->where('status', 'published')
            ->where('created_at', '<=', now())
            ->whereHas('slugable', fn ($query) => $query->where('key', '!=', ''))
            ->with([
                'slugable',
                'author' => fn ($relation) => $relation->morphWith([Author::class => ['slugable']]),
                'metadata',
                'categories' => fn ($query) => $query->where('categories.status', 'published'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $lead = $stories->shift();
        $sections = [];

        // Reserve genuine matches before building Briefs. A multi-topic story
        // appears once, with the topic that placed it on that desk.
        foreach (self::DESKS as $key => $desk) {
            $items = [];

            foreach ($stories as $index => $post) {
                $topic = $post->categories->first(fn ($category) => in_array($category->name, $desk['topics'], true));

                if (! $topic) {
                    continue;
                }

                $items[] = ['post' => $post, 'topic' => $topic->name];
                $stories->forget($index);

                if (count($items) === $desk['limit']) {
                    break;
                }
            }

            if ($items) {
                $sections[$key] = ['title' => $desk['title'], 'items' => $items];
            }
        }

        if ($stories->isNotEmpty()) {
            $sections['briefs'] = [
                'title' => 'Briefs',
                'items' => $stories->map(fn (Post $post) => [
                    'post' => $post,
                    'topic' => $post->categories->first()?->name ?? 'News',
                ])->values()->all(),
            ];
        }

        return compact('lead', 'sections');
    }
}

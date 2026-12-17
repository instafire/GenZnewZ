<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesPosts;
use Tests\TestCase;
use Tests\Traits\RefreshDatabaseWithPlugins;

/**
 * Guards the agent bulk-read surfaces added 2026-12-17:
 *  - GET /llms-full.txt serves the most recent published articles as one
 *    dynamically generated Markdown document (the full-text companion to
 *    the curated /llms.txt), honouring ?limit= and excluding drafts.
 *  - public/.well-known/agent.json stays valid JSON and keeps pointing at
 *    the live discovery/read surfaces.
 */
class LlmsFullTest extends TestCase
{
    use CreatesPosts;
    use RefreshDatabaseWithPlugins;

    protected function setUp(): void
    {
        parent::setUp();

        // llms-full.txt is cached until the newest article changes; a stale
        // entry from an earlier test would make these assertions meaningless.
        Cache::flush();
    }

    public function test_llms_full_returns_recent_articles_as_one_markdown_document(): void
    {
        $this->createPost(['name' => 'First Bulk Story', 'content' => '<p>Alpha body text.</p>']);
        $this->createPost(['name' => 'Second Bulk Story', 'content' => '<p>Beta body text.</p>']);

        $response = $this->get('/llms-full.txt');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $response->assertSee('# GenZ NewZ - Full Text (llms-full.txt)', false);
        $response->assertSee('- Articles: 2', false);
        $response->assertSee('# First Bulk Story', false);
        $response->assertSee('Alpha body text.', false);
        $response->assertSee('# Second Bulk Story', false);
        $response->assertSee('Beta body text.', false);
    }

    public function test_llms_full_limit_is_respected(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->createPost(['name' => "Limited Story {$i}"]);
        }

        $response = $this->get('/llms-full.txt?limit=2');

        $response->assertOk();
        $response->assertSee('- Articles: 2', false);
        $this->assertSame(2, substr_count($response->getContent(), '# Limited Story'));
    }

    public function test_llms_full_excludes_unpublished_posts(): void
    {
        $this->createPost(['name' => 'Visible Story']);
        $this->createPost(['name' => 'Hidden Draft Story', 'status' => 'draft']);

        $response = $this->get('/llms-full.txt');

        $response->assertOk();
        $response->assertSee('Visible Story', false);
        $response->assertDontSee('Hidden Draft Story', false);
    }

    public function test_agent_discovery_file_is_valid_and_points_at_live_surfaces(): void
    {
        $path = public_path('.well-known/agent.json');
        $this->assertFileExists($path);

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($data);
        $this->assertSame('https://genznewz.com/llms-full.txt', $data['discovery']['llms_full_txt'] ?? null);
        $this->assertSame('https://genznewz.com/llms-full.txt', $data['read_api']['bulk_full_text'] ?? null);
        $this->assertSame('https://genznewz.com/llms.txt', $data['discovery']['llms_txt'] ?? null);
    }
}

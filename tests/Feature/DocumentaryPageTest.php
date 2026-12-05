<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentaryPageTest extends TestCase
{
    public function test_documentary_page_lists_every_film_in_batch_order(): void
    {
        $response = $this->get(route('documentaries'))->assertOk()
            ->assertSee('Documentaries | AVX Engineering Solutions')->assertSee('The Collection')
            ->assertSee(config('seo.descriptions.documentaries'));
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $choices = $xpath->query('//a[@data-documentary-choice]');
        $this->assertCount(4, $choices);
        foreach (config('documentaries.films') as $index => $film) {
            $choice = $choices->item($index);
            $this->assertSame($film['id'], $choice->getAttribute('data-film-id'));
            $this->assertSame($film['batch'], $choice->getAttribute('data-film-batch'));
            $this->assertSame(route('documentaries.video', $film['id']), $choice->getAttribute('href'));
            $this->assertFileExists(public_path('documentary-'.$film['id'].'.mp4'));
            $poster = getimagesize(public_path('documentary-'.$film['id'].'.jpg'));
            $this->assertSame(IMAGETYPE_JPEG, $poster[2]);
        }
        $this->assertCount(1, $xpath->query('//a[@data-documentary-choice and @aria-current="true"]'));
    }

    public function test_the_player_does_not_autoplay_or_preload_large_videos_and_supports_mobile_controls(): void
    {
        $response = $this->get(route('documentaries'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $players = $xpath->query('//video[@data-documentary-video]');
        $this->assertCount(1, $players);
        $player = $players->item(0);
        $this->assertTrue($player->hasAttribute('controls'));
        $this->assertTrue($player->hasAttribute('playsinline'));
        $this->assertFalse($player->hasAttribute('autoplay'));
        $this->assertSame('none', $player->getAttribute('preload'));
        $this->assertNotEmpty($player->getAttribute('poster'));
        $response->assertSee('data-documentary-fallback', false)->assertDontSee('app/reports');
    }

    public function test_header_mobile_navigation_and_footer_link_to_documentaries(): void
    {
        $response = $this->get(route('documentaries'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach (['//nav[@aria-label="Main"]', '//nav[@aria-label="Mobile"]', '//footer'] as $region) {
            $links = $xpath->query($region.'//a[@href="'.route('documentaries').'"]');
            $this->assertCount(1, $links);
            if ($region !== '//footer') {
                $this->assertSame('page', $links->item(0)->getAttribute('aria-current'));
                $this->assertFalse($links->item(0)->hasAttribute('data-nav-link'));
            }
        }
        $this->get(route('home'))->assertOk()->assertSee(route('documentaries'));
        $this->get(route('drone-systems'))->assertOk()->assertSee('aria-current="page"', false);
    }

    public function test_empty_collection_has_a_useful_message_without_a_broken_player(): void
    {
        config(['documentaries.films' => []]);
        $this->get(route('documentaries'))->assertOk()->assertSee('More stories are on the way.')
            ->assertDontSee('data-documentary-player', false);
    }

    public function test_film_titles_are_escaped(): void
    {
        $films = config('documentaries.films');
        $films[0]['title'] = '<script>alert(1)</script>';
        config(['documentaries.films' => $films]);
        $this->get(route('documentaries'))->assertOk()->assertSee($films[0]['title'])
            ->assertDontSee($films[0]['title'], false);
    }

    #[TestWith(['bytes=0-31', 0, 31])]
    #[TestWith(['bytes=1000-1063', 1000, 1063])]
    #[TestWith(['bytes=-32', -32, -1])]
    public function test_video_playback_returns_the_requested_bytes_for_seeking(string $range, int $start, int $end): void
    {
        $path = public_path('documentary-batch-1-calibration.mp4');
        $size = filesize($path);
        $start = $start < 0 ? $size + $start : $start;
        $end = $end < 0 ? $size + $end : $end;
        $response = $this->withHeaders(['Range' => $range])->get(route('documentaries.video', 'batch-1-calibration'))
            ->assertStatus(206)->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Type', 'video/mp4')->assertHeader('Content-Range', "bytes {$start}-{$end}/{$size}")
            ->assertHeader('Content-Length', (string) ($end - $start + 1));

        ob_start();
        $response->baseResponse->sendContent();
        $content = ob_get_clean();
        $this->assertSame(file_get_contents($path, false, null, $start, $end - $start + 1), $content);
    }

    public function test_open_ended_ranges_support_playing_from_a_later_position(): void
    {
        $size = filesize(public_path('documentary-batch-1-calibration.mp4'));
        $start = $size - 128;
        $this->withHeaders(['Range' => 'bytes='.$start.'-'])->get(route('documentaries.video', 'batch-1-calibration'))
            ->assertStatus(206)->assertHeader('Content-Length', '128')
            ->assertHeader('Content-Range', 'bytes '.$start.'-'.($size - 1).'/'.$size);
    }

    public function test_invalid_ranges_are_rejected_and_head_advertises_seeking(): void
    {
        $size = filesize(public_path('documentary-batch-1-calibration.mp4'));
        $this->withHeaders(['Range' => 'bytes='.$size.'-'])->get(route('documentaries.video', 'batch-1-calibration'))
            ->assertStatus(416)->assertHeader('Content-Range', 'bytes */'.$size);
        $this->withHeaders(['Range' => ''])->head(route('documentaries.video', 'batch-1-calibration'))
            ->assertOk()->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', (string) $size);
    }

    public function test_only_configured_existing_films_can_be_served(): void
    {
        $this->get(route('documentaries.video', 'unknown-film'))->assertNotFound();
        foreach (['batch-1-day-2', 'batch-1-day-2-flight'] as $removedFilm) {
            $this->get(route('documentaries.video', $removedFilm))->assertNotFound();
            $this->assertFileDoesNotExist(public_path('documentary-'.$removedFilm.'.mp4'));
            $this->assertFileDoesNotExist(public_path('documentary-'.$removedFilm.'.jpg'));
        }
        $this->get('/documentaries/..%2F.env/video')->assertNotFound();
        config(['documentaries.films' => [['id' => 'missing-file']]]);
        $this->get(route('documentaries.video', 'missing-file'))->assertNotFound();
    }
}

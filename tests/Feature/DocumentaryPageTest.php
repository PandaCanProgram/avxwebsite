<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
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
        $this->assertCount(5, $choices);
        foreach (config('documentaries.films') as $index => $film) {
            $choice = $choices->item($index);
            $this->assertSame($film['id'], $choice->getAttribute('data-film-id'));
            $this->assertSame($film['batch'], $choice->getAttribute('data-film-batch'));
            $this->assertSame(asset('documentary-'.$film['id'].'.mp4'), $choice->getAttribute('href'));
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
}

@php($firstFilm = $films->first())

<x-site-layout title="Documentaries" page-class="portfolio-page documentary-page">
    <a href="#documentary-main" class="portfolio-skip">Skip to documentaries</a>
    <main id="documentary-main" class="documentary-main" tabindex="-1">
        <div class="mx-auto max-w-7xl px-4 sm:px-8">
            <a class="portfolio-back-link" href="{{ route('home') }}">&larr; Back to Home</a>
            <section class="documentary-hero" aria-labelledby="documentary-title">
                <div><p class="portfolio-eyebrow">AVX / Documentary Series</p><h1 id="documentary-title">Behind<br>Every <span>Build.</span></h1><p class="documentary-intro">The people. The process. The moments in between. Get a closer look at AVX through our documentary collection.</p><a class="documentary-watch-link" href="#documentary-player"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m8 5 11 7-11 7V5Z"/></svg> Explore the Films <span aria-hidden="true">&darr;</span></a></div>
                <div class="documentary-hero-note"><span class="documentary-series-label">From the AVX Archive</span><dl><div><dt>Films</dt><dd>{{ str_pad($films->count(), 2, '0', STR_PAD_LEFT) }}</dd></div><div><dt>Batches</dt><dd>{{ str_pad($films->pluck('batch')->unique()->count(), 2, '0', STR_PAD_LEFT) }}</dd></div></dl><p>Small moments.<br>A bigger story.</p></div>
            </section>
            @if ($firstFilm)
                <section class="documentary-viewer" id="documentary-player" data-documentary-player aria-labelledby="documentary-player-heading">
                    <div class="documentary-section-heading"><h2 id="documentary-player-heading">The Collection</h2><span>{{ $films->count() }} films &middot; Choose a story below</span></div>
                    <div class="documentary-cinema">
                        <div class="documentary-feature">
                            <div class="documentary-screen">
                                <span class="documentary-screen-label" aria-hidden="true">AVX / Films</span>
                                <video id="documentary-video" controls playsinline preload="none" poster="{{ asset('documentary-'.$firstFilm['id'].'.jpg') }}" aria-label="{{ $firstFilm['batch'].' — '.$firstFilm['title'] }}" data-documentary-video>
                                    <source src="{{ route('documentaries.video', $firstFilm['id']) }}" type="video/mp4">
                                    Your browser does not support embedded video. <a href="{{ route('documentaries.video', $firstFilm['id']) }}">Open the video</a>.
                                </video>
                            </div>
                            <div class="documentary-film-info">
                                <div class="documentary-film-meta"><span data-documentary-batch>{{ $firstFilm['batch'] }}</span><span aria-hidden="true">/</span><span data-documentary-duration>{{ $firstFilm['duration'] }}</span><span>Documentary</span></div>
                                <h3 data-documentary-title>{{ $firstFilm['title'] }}</h3><p data-documentary-description>{{ $firstFilm['description'] }}</p>
                                <p class="documentary-player-status" data-documentary-status role="status">Press play to watch. Use the player controls for sound and full screen.</p>
                                <p class="documentary-video-error" data-documentary-error role="alert" hidden>The video could not be played. Check your connection and try <a href="{{ route('documentaries.video', $firstFilm['id']) }}" data-documentary-fallback>opening the video directly</a>.</p>
                            </div>
                        </div>
                        <aside class="documentary-playlist" aria-label="Documentary playlist">
                            <div class="documentary-playlist-heading"><span>Watch the Series</span><span data-documentary-position>01 / {{ str_pad($films->count(), 2, '0', STR_PAD_LEFT) }}</span></div>
                            @foreach ($films->groupBy('batch') as $batch => $batchFilms)
                                <div class="documentary-batch"><h3>{{ $batch }}</h3><ol>
                                    @foreach ($batchFilms as $film)
                                        <li><a class="documentary-film-choice" href="{{ route('documentaries.video', $film['id']) }}" data-documentary-choice data-film-id="{{ $film['id'] }}" data-film-title="{{ $film['title'] }}" data-film-batch="{{ $film['batch'] }}" data-film-description="{{ $film['description'] }}" data-film-duration="{{ $film['duration'] }}" data-film-poster="{{ asset('documentary-'.$film['id'].'.jpg') }}" aria-controls="documentary-video" @if ($film['id'] === $firstFilm['id']) aria-current="true" @endif>
                                            <span class="documentary-choice-poster"><img src="{{ asset('documentary-'.$film['id'].'.jpg') }}" alt="" width="72" height="100" loading="lazy"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m8 5 11 7-11 7V5Z"/></svg></span>
                                            <span class="documentary-choice-copy"><strong>{{ $film['title'] }}</strong><span>{{ $film['batch'] }} &middot; {{ $film['duration'] }}</span><small data-documentary-choice-state>{{ $film['id'] === $firstFilm['id'] ? 'Selected' : 'Watch film' }}</small></span><span class="documentary-choice-arrow" aria-hidden="true">&nearr;</span>
                                        </a></li>
                                    @endforeach
                                </ol></div>
                            @endforeach
                            <p class="documentary-playlist-note">A closer look, one film at a time.</p>
                        </aside>
                    </div>
                </section>
            @else
                <section class="documentary-empty"><h2>More stories are on the way.</h2><p>Check back soon for our documentary collection.</p></section>
            @endif
            <div class="portfolio-next"><div><p class="portfolio-eyebrow">From the story to the work</p><h2>Explore what we build.</h2></div><a href="{{ route('projects') }}">View Our Projects <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M5 19 19 5M5 5h14v14"/></svg></a></div>
        </div>
    </main>
</x-site-layout>

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentaryController extends Controller
{
    public function index(): View
    {
        return view('documentaries', ['films' => collect(config('documentaries.films'))]);
    }

    public function video(Request $request, string $film): BinaryFileResponse
    {
        abort_unless(collect(config('documentaries.films'))->contains('id', $film), 404);
        $path = public_path('documentary-'.$film.'.mp4');
        abort_unless(is_file($path), 404);

        $size = filesize($path);
        $range = $request->header('Range', '');
        if ($request->isMethod('GET') && preg_match('/^bytes=(\d+)-(\d*)$/D', $range, $matches)) {
            $start = (int) $matches[1];
            $end = $matches[2] === '' ? $size - 1 : (int) $matches[2];
            abort_if($start >= $size || $end < $start, 416, 'Requested video range is not available.', [
                'Content-Range' => 'bytes */'.$size,
                'Accept-Ranges' => 'bytes',
            ]);
        }

        return response()->file($path, [
            'Content-Type' => 'video/mp4',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

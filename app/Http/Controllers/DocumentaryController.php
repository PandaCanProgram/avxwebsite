<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DocumentaryController extends Controller
{
    public function index(): View
    {
        return view('documentaries', ['films' => collect(config('documentaries.films'))]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\Manual;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ManualController extends Controller
{
    public function __invoke(Request $request, Manual $manual): Response
    {
        return Inertia::render('manual/index', ['parts' => $manual->partsFor($request->user())]);
    }
}

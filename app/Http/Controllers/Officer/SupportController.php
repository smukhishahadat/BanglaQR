<?php

namespace App\Http\Controllers\Officer;

use Illuminate\View\View;

class SupportController extends OfficerController
{
    public function index(): View
    {
        return view('officer.support', ['support' => config('bangla_qr.support')]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class MoreController extends Controller
{
    public function __invoke()
    {
        return view('admin.more', ['tab' => 'more']);
    }
}

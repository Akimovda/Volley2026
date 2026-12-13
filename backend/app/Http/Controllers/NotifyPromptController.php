<?php

namespace App\Http\Controllers;

use App\Services\NotifyPromptService;
use Illuminate\Http\Request;

class NotifyPromptController extends Controller
{
    public function dismiss(Request $request, NotifyPromptService $svc)
    {
        $svc->dismissCard($request->user());

        return response()->json(['ok' => true]);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegacySiapRedirectController extends Controller
{
    public function redirectPublic(Request $request, ?string $any = null): RedirectResponse
    {
        return $this->redirectToTarget($request, route('siap.index'), $any);
    }

    public function redirectAdmin(Request $request, ?string $any = null): RedirectResponse
    {
        return $this->redirectToTarget($request, route('admin.siap.index'), $any);
    }

    private function redirectToTarget(Request $request, string $baseUrl, ?string $any): RedirectResponse
    {
        $target = rtrim($baseUrl, '/');
        if ($any !== null && $any !== '') {
            $target .= '/'.ltrim($any, '/');
        }

        $query = $request->getQueryString();
        if ($query !== null && $query !== '') {
            $target .= '?'.$query;
        }

        return redirect()->away($target, 301);
    }
}

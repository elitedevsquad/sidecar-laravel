<?php

namespace EliteDevSquad\SidecarLaravel\Http\Controllers;

use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, URL};

readonly class LoginAsRedirectController
{
    public function __invoke(Request $request, int|string $user): RedirectResponse
    {
        if (! config('devsquad-sidecar.enabled') || app()->isProduction()) {
            abort(403, 'Sidecar is disabled.');
        }

        if (! $request->hasValidRelativeSignatureWhileIgnoring(['redirect']) && ! $request->hasValidSignatureWhileIgnoring(['redirect'])) {
            abort(403, $this->invalidLinkReason($request, $user));
        }

        session()->put('fake_login', true);

        Auth::loginUsingId($user);

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $redirect = $request->query('redirect');

        if (is_string($redirect) && $redirect !== '' && parse_url($redirect, PHP_URL_HOST) === $request->getHost()) {
            return redirect()->to($redirect);
        }

        return redirect('/');
    }

    private function invalidLinkReason(Request $request, int|string $user): string
    {
        $reason = match (true) {
            str_contains($request->server->getString('QUERY_STRING'), '&amp;') => 'This login link has "&amp;" where "&" should be; open it exactly as printed.',
            ! $request->has('signature') => 'This login link has no signature; the query string was cut.',
            ! URL::signatureHasNotExpired($request) => 'This login link has expired.',
            default => 'This login link was changed after it was signed.',
        };

        return $reason.' Generate a new one with: php artisan sidecar:login-url '.$user;
    }
}

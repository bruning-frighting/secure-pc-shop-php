<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** HTTP Security Headers cho mọi phản hồi web (CSP có nonce, HSTS, X-Frame-Options, ...). */
final class SecurityHeaders
{
    private const GATEWAYS = 'https://sandbox.vnpayment.vn https://test-payment.momo.vn https://payment.momo.vn';

    /** Các trang có dữ liệu cá nhân: không được cache trên trình duyệt / proxy. */
    private const PERSONAL_PREFIXES = ['/tai-khoan', '/quan-tri', '/thanh-toan', '/don-hang', '/tra-cuu', '/dat-lai', '/xac-minh'];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(22);
        $request->attributes->set('csp_nonce', $nonce);
        View::share('cspNonce', $nonce);

        $response = $next($request);

        $csp = "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self'; img-src 'self' data:; "
            ."font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
            ."form-action 'self' ".self::GATEWAYS."; frame-ancestors 'none'";

        if (config('security.https')) {
            $csp .= '; upgrade-insecure-requests';
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->remove('Server');
        $response->headers->remove('X-Powered-By');

        if ($request->user() !== null || $this->isPersonalPath($request->getPathInfo())) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }

    private function isPersonalPath(string $path): bool
    {
        foreach (self::PERSONAL_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }
}

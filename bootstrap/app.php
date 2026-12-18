<?php

use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionGuard;
use App\Http\Middleware\ThrottlePerRoute;
use App\Support\ErrorPage;
use App\Support\SecurityExceptionLogger;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../app/Support/helpers.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        if (filter_var(env('TRUST_PROXY', false), FILTER_VALIDATE_BOOLEAN)) {
            // Chạy sau nginx: lấy IP/giao thức thật của client cho rate-limit và nhật ký
            $middleware->trustProxies(at: '*');
        }

        $middleware->web(append: [
            SecurityHeaders::class,
            SessionGuard::class,
        ]);

        // MoMo IPN là POST máy-chủ-tới-máy-chủ, không có CSRF token (Flask: csrf.exempt).
        // VNPay IPN là GET nên không cần miễn trừ.
        $middleware->validateCsrfTokens(except: ['thanh-toan/momo/ipn']);

        $middleware->alias([
            'auth.shop' => Authenticate::class,
            'customer' => RequireRole::class.':customer',
            'admin' => RequireRole::class.':admin',
            // Bộ đếm giới hạn tốc độ riêng cho từng route (bản mặc định dùng chung một bộ đếm theo IP).
            'throttle' => ThrottlePerRoute::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Không đưa mật khẩu / mã xác thực vào session khi form lỗi validate (old input).
        $exceptions->dontFlash(['password', 'password_confirmation', 'confirm', 'current_password', 'code']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Trang lỗi chung cho mọi lỗi HTML: không hiển thị stack trace hay thông tin máy chủ.
        $exceptions->render(function (Throwable $e, Request $request) {
            SecurityExceptionLogger::record($e, $request);

            if ($e instanceof ValidationException || $e instanceof AuthenticationException || $request->expectsJson()) {
                return null;
            }

            [$status, $title, $message] = ErrorPage::resolve($e);

            try {
                return response()->view('errors.error', ['code' => $status, 'title' => $title, 'message' => $message], $status);
            } catch (Throwable) {
                // Dự phòng khi layout không render được (vd. route chưa đăng ký): HTML tĩnh, không có dữ liệu động.
                return response('<!doctype html><html lang="vi"><meta charset="utf-8"><title>'.$status.'</title><h1>'.$status.'</h1><p>'.e($message).'</p></html>', $status)
                    ->header('Content-Type', 'text/html; charset=UTF-8');
            }
        });
    })->create();

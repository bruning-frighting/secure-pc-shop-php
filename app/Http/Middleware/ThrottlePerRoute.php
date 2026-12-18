<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Thay cho middleware `throttle` mặc định: mỗi route có bộ đếm riêng.
 *
 * Bản gốc của Laravel băm (domain|ip) hoặc user id làm khóa cho MỌI route dạng `throttle:N,M`,
 * nên các route dùng chung một bộ đếm và thời hạn của bộ đếm do route được gọi đầu tiên quyết định:
 * gọi /tim-kiem (hạn 1 phút) trước thì giới hạn "5 lần/giờ" của đăng ký, quên mật khẩu chỉ còn ~5 lần/phút,
 * và người dùng tìm kiếm hơn 10 lần bị khóa đăng nhập. Thêm phương thức + URI của route vào khóa để tách bộ đếm.
 */
final class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $scope = $route !== null ? implode(',', $route->methods()).' '.$route->uri() : $request->path();

        return hash('sha256', $scope.'|'.parent::resolveRequestSignature($request));
    }
}

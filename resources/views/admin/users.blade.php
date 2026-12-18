@extends('layouts.admin')
@section('title', 'Khách hàng')
@section('heading', 'Khách hàng')
@section('content')
<div class="toolbar">
  <form method="get" class="filters-inline">
    <div class="input-icon"><x-icon name="search" /><input class="input" type="search" name="q" value="{{ $term }}" placeholder="Tìm theo email" maxlength="100"></div>
    <button class="btn btn-outline" type="submit">Tìm</button>
  </form>
  <p class="muted small">Số điện thoại được che một phần để bảo vệ dữ liệu cá nhân.</p>
</div>
<section class="panel flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Khách hàng</th><th>Số điện thoại</th><th>Ngày tham gia</th><th class="c">Đơn hàng</th><th>Bảo mật</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    @forelse ($users as $u)
    <tr class="{{ $u->is_active ? '' : 'row-muted' }}">
      <td><b>{{ $u->full_name }}</b>@if ($u->is_admin) <span class="badge badge-info">Quản trị</span>@endif<br><small class="muted">{{ $u->email }}</small></td>
      <td class="nowrap">{{ $phones[$u->id] ?? '—' }}</td>
      <td class="nowrap">{{ $u->created_at->format('d/m/Y') }}</td>
      <td class="c">{{ $orderCounts[$u->id] ?? 0 }}</td>
      <td>@if ($u->has_mfa)<span class="badge badge-ok"><x-icon name="shield-check" class="ic-xs" /> 2 lớp</span>@else<span class="badge badge-muted">Mật khẩu</span>@endif</td>
      <td>@if (! $u->is_active)<span class="badge badge-danger">Đã khóa</span>@elseif ($u->locked_until && $u->locked_until->isFuture())<span class="badge badge-warn">Tạm khóa</span>@else<span class="badge badge-ok">Hoạt động</span>@endif</td>
      <td class="r">
        @if (! $u->is_admin)
        <form method="post" action="{{ route('admin.user_toggle', ['uid' => $u->id]) }}" class="inline">
          @csrf
          <button class="btn btn-sm {{ $u->is_active ? 'btn-outline' : 'btn-primary' }}" type="submit" data-confirm="{{ $u->is_active ? 'Khóa tài khoản này? Khách sẽ bị đăng xuất khỏi mọi thiết bị.' : 'Mở khóa tài khoản này?' }}"><x-icon name="{{ $u->is_active ? 'lock' : 'key-round' }}" /> {{ $u->is_active ? 'Khóa' : 'Mở khóa' }}</button>
        </form>
        @endif
      </td>
    </tr>
    @empty
    <tr><td colspan="7" class="muted center">Không có khách hàng.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</section>
@endsection

@extends('layouts.admin')
@section('title', 'Nhật ký bảo mật')
@section('heading', 'Nhật ký bảo mật')
@section('content')
<div class="toolbar">
  <form method="get" class="filters-inline">
    <select class="input" name="su_kien">
      <option value="">Tất cả sự kiện</option>
      @foreach ($kinds as $k)<option value="{{ $k }}" @selected($event === $k)>{{ $labels[$k] ?? $k }}</option>@endforeach
    </select>
    <button class="btn btn-outline" type="submit"><x-icon name="funnel" /> Lọc</button>
  </form>
  <p class="muted small">Chỉ quản trị viên xem được trang này. Khách hàng không thấy nhật ký.</p>
</div>
<section class="panel flush">
  <div class="panel-head pad"><h2>Sự kiện ứng dụng</h2><span class="muted small">300 sự kiện gần nhất</span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Thời gian</th><th>Sự kiện</th><th>Tài khoản</th><th>IP</th><th>Chi tiết</th></tr></thead>
    <tbody>@forelse ($events as $e)<tr>
      <td class="nowrap">{{ $e->created_at->format('H:i:s d/m') }}</td>
      <td><span class="badge {{ in_array($e->event, $alerts, true) ? 'badge-danger' : 'badge-muted' }}">{{ $labels[$e->event] ?? $e->event }}</span></td>
      <td>{{ $e->user_id ? '#'.$e->user_id : '' }}</td><td class="mono">{{ $e->ip }}</td><td class="small">{{ $e->detail }}</td></tr>
    @empty
    <tr><td colspan="5" class="muted center">Chưa có sự kiện.</td></tr>
    @endforelse</tbody>
  </table></div>
</section>
<section class="panel flush">
  <div class="panel-head pad"><h2>Nhật ký thay đổi dữ liệu (trigger SQL Server)</h2><span class="muted small">200 bản ghi gần nhất</span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Thời gian</th><th>Bảng</th><th>ID</th><th>Thao tác</th><th>Người dùng CSDL</th><th>Trước</th><th>Sau</th></tr></thead>
    <tbody>@forelse ($audits as $a)<tr>
      <td class="nowrap">{{ $a->changed_at->format('H:i:s d/m') }}</td><td>{{ $a->table_name }}</td><td>{{ $a->record_id }}</td>
      <td><span class="badge badge-info">{{ $a->action }}</span></td><td class="mono small">{{ $a->db_user }}</td>
      <td class="mono small clip">{{ $a->old_data }}</td><td class="mono small clip">{{ $a->new_data }}</td></tr>
    @empty
    <tr><td colspan="7" class="muted center">Chưa có dữ liệu.</td></tr>
    @endforelse</tbody>
  </table></div>
</section>
@endsection

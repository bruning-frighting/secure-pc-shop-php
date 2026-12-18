@extends('shop._page')
@section('title', 'Chính sách bảo mật')
@section('doc')
<h1>Chính sách bảo mật thông tin khách hàng</h1>
<h2>1. Thông tin chúng tôi thu thập</h2>
<p>Họ tên, email, số điện thoại và địa chỉ giao hàng khi bạn đăng ký tài khoản hoặc đặt hàng. Chúng tôi không thu thập và không lưu thông tin thẻ ngân hàng của bạn.</p>
<h2>2. Mục đích sử dụng</h2>
<p>Xử lý và giao đơn hàng, gửi mã xác thực, thông báo trạng thái đơn hàng và hỗ trợ bảo hành. Chúng tôi không bán hay chia sẻ thông tin của bạn cho bên thứ ba vì mục đích quảng cáo.</p>
<h2>3. Cách chúng tôi bảo vệ thông tin</h2>
<ul class="bullets">
  <li>Toàn bộ kết nối tới website được mã hóa.</li>
  <li>Mật khẩu được lưu dưới dạng băm một chiều, không ai, kể cả nhân viên cửa hàng, xem được mật khẩu của bạn.</li>
  <li>Số điện thoại và địa chỉ được mã hóa trước khi lưu trữ.</li>
  <li>Thanh toán bằng thẻ và ví điện tử được thực hiện trên cổng thanh toán của VNPay và MoMo.</li>
  <li>Bạn có thể bật xác thực 2 lớp bằng ứng dụng xác thực, mã gửi qua email/{{ \App\Services\Notify::phoneChannel() }} hoặc khóa bảo mật (passkey) trong mục Bảo mật đăng nhập.</li>
</ul>
<h2>4. Quyền của bạn</h2>
<p>Bạn có thể xem, chỉnh sửa thông tin cá nhân trong trang tài khoản, đăng xuất khỏi mọi thiết bị hoặc liên hệ cửa hàng để yêu cầu xóa dữ liệu theo quy định của Nghị định 13/2023/NĐ-CP về bảo vệ dữ liệu cá nhân.</p>
<h2>5. Lưu ý an toàn</h2>
<p>Nhân viên {{ config('shop.name') }} không bao giờ hỏi mật khẩu hay mã xác thực của bạn. Hãy bỏ qua mọi tin nhắn, cuộc gọi yêu cầu cung cấp các thông tin này.</p>
@endsection

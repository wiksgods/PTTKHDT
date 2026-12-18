# CGV Cinemas — Hệ thống Quản lý & Đặt vé Xem phim (PHP Laravel 12)

Ứng dụng Web chuẩn **PHP Laravel 12 + Blade + Tailwind CSS v4**, tổ chức theo kiến trúc phân lớp (`Http` / `Services` / `Repositories` / `Models`) với 25 model nghiệp vụ và lược đồ CSDL quan hệ chuẩn hóa cho môn **Phân tích thiết kế hướng đối tượng (PTTKHDT)**.

- **Thiết kế giao diện Figma (27 màn hình Live)**: [CGV Cinemas — Figma](https://www.figma.com/design/ZAFAYTyHWJpeYwHo2uSyDl/CGV-Cinemas---Web-Hien-Tai--CNPM---PTTKHDT-?node-id=7-3&t=sApiFIm5M5WWc2G5-1)

## Tính năng chính

- **Khách hàng**: Đăng ký & xác thực **Email OTP** (6 số, tối đa 5 lần thử), quên/đặt lại mật khẩu; Khám phá phim (Hero video trailer MP4, slider ghim phim, lịch 7 ngày + lọc rạp/định dạng/thể loại, giao diện responsive Desktop & Mobile 390px); So sánh tất cả rạp phù hợp (`/schedule`); Chọn ghế trực quan, combo F&B, voucher, đổi điểm hội viên; Thanh toán qua **VietQR / Ngân hàng (payOS)**, MoMo/ZaloPay, thẻ ngân hàng & cổng thử nghiệm; Vé của tôi (QR từng ghế, lịch sử đặt vé, lịch sử thanh toán, gửi lại email xác nhận, đổi email OTP, gửi hỗ trợ) và trang Ưu đãi & hạng thành viên.
- **Vận hành rạp (POS / Rạp)**: Tổng quan vận hành, POS bán vé tại quầy, Quầy Bắp nước F&B & Kho nguyên liệu / Phiếu kho / Kiểm kê ca, Soát vé QR cửa phòng, Hoàn vé & xử lý hỗ trợ, Mở/đóng ca & lập Biên bản bàn giao ca.
- **Quản trị & Kế toán**: Quản lý Phim (upload trailer MP4, ghim Hero) & Lập lịch chiếu kiểm tra xung đột; Quản lý Cụm rạp, Phòng chiếu & Sơ đồ ghế; Bảng giá vé, Combo & Voucher; Hội viên, Nhân sự & Phân quyền; Báo cáo đối soát doanh thu ca & xuất CSV/Excel, PDF; **Cấu hình Web (28 tham số)** gồm trang chủ, ưu đãi, quy định đặt/hoàn vé và cổng thanh toán.

## Chạy nhanh ở local (PHP 8.2+ & Node 20+)

```bash
cp .env.example .env
composer install
php artisan key:generate
npm install
npm run build
php artisan migrate:fresh --seed
php artisan serve
```

Mở trình duyệt tại: `http://127.0.0.1:8000` (hoặc chạy `..\run-cgv-web.bat` từ thư mục gốc repo).

### Chuyển sang MySQL (XAMPP / phpMyAdmin)
1. Khởi động Apache & MySQL trong XAMPP, tạo database trống `cgv_cinemas`.
2. Mở `.env`, bỏ comment cụm `DB_CONNECTION=mysql` (và comment `DB_CONNECTION=sqlite`).
3. Chạy lại `php artisan migrate:fresh --seed`.

## Tài khoản demo nhanh
- **Khách hàng (Gold Member)**: `minhanh@gmail.com` (hoặc SĐT `0909123456`) / `cgv2026demo`
- **Nhân viên bán vé (POS)**: `NV01` / `cgv2026demo`
- **Nhân viên soát vé (QR)**: `NV02` / `cgv2026demo`
- **Kế toán rạp**: `NV03` / `cgv2026demo`
- **Quản lý rạp (Admin)**: `QL01` / `cgv2026demo`

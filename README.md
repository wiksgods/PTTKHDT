# CGV Cinemas — Phân tích & Thiết kế Hướng đối tượng (PTTKHDT)

Hệ thống Quản lý & Đặt vé Xem phim CGV Cinemas (tài liệu thiết kế UML, Wireframe UI/UX và ứng dụng Web chuẩn **PHP Laravel 12**).

- **Thiết kế giao diện Figma (27 màn hình Live)**: [CGV Cinemas — Figma](https://www.figma.com/design/ZAFAYTyHWJpeYwHo2uSyDl/CGV-Cinemas---Web-Hien-Tai--CNPM---PTTKHDT-?node-id=7-3&t=sApiFIm5M5WWc2G5-1)

## Cấu trúc thư mục

- `diagrams/PTTK_CGV_29_sheet_Use_Case.drawio`: Bộ sơ đồ phân tích thiết kế hướng đối tượng (Use Case, Hoạt động, Lớp phân tích tổng quát & nhóm lớp chi tiết, Tuần tự).
- `diagrams/PTTK_CGV_Wireframe_GiaoDien.drawio`: Bộ Wireframe giao diện hệ thống (22 sheet từ xác thực Email OTP, trang chủ Desktop/Mobile 390px, đặt vé & VietQR payOS đến vận hành & cấu hình quản trị).
- `cgv-web/`: Mã nguồn ứng dụng web **PHP Laravel 12 + Blade + Tailwind CSS v4**, kiến trúc 3 lớp (`Http` / `Services` / `Repositories` / `Models`) với 25 model nghiệp vụ.
- `run-cgv-web.bat`: Script khởi chạy nhanh trên Windows.

## Chạy project ở local

### Cách 1: Chạy nhanh bằng script (Windows)
Nhấp đúp hoặc chạy:
```bat
run-cgv-web.bat
```

### Cách 2: Chạy thủ công (PHP 8.2+ & Node 20+)
```bash
git clone https://github.com/wiksgods/PTTKHDP.git
cd PTTKHDP/cgv-web
cp .env.example .env
composer install
php artisan key:generate
npm install
npm run build
php artisan migrate:fresh --seed
php artisan serve
```

Mở trình duyệt tại: `http://127.0.0.1:8000` (chi tiết cấu hình MySQL xem thêm tại [cgv-web/README.md](cgv-web/README.md)).

## Tài khoản demo nhanh

- **Khách hàng (Hội viên Gold)**: `minhanh@gmail.com` (hoặc SĐT `0909123456`) / `cgv2026demo`
- **Nhân viên bán vé (POS)**: `NV01` / `cgv2026demo`
- **Nhân viên soát vé (QR)**: `NV02` / `cgv2026demo`
- **Kế toán rạp**: `NV03` / `cgv2026demo`
- **Quản lý rạp (Admin)**: `QL01` / `cgv2026demo`

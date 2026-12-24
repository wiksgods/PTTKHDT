# CGV Cinemas — Phân tích & Thiết kế Hướng đối tượng (PTTKHDT)

Hệ thống Quản lý & Đặt vé Xem phim tại Hệ thống Rạp **CGV Cinemas** — bao gồm bộ tài liệu phân tích thiết kế UML đầy đủ, thiết kế giao diện Figma, script cơ sở dữ liệu MySQL 8 (`36` bảng) và ứng dụng Web chuẩn **PHP Laravel 12** kiến trúc 3 lớp.

- **Thiết kế giao diện Figma (27 màn hình Live)**: [CGV Cinemas — Figma](https://www.figma.com/design/ZAFAYTyHWJpeYwHo2uSyDl/CGV-Cinemas---Web-Hien-Tai--CNPM---PTTKHDT-?node-id=7-3&t=sApiFIm5M5WWc2G5-1)

## Cấu trúc thư mục

- `cgv-web/`: Mã nguồn ứng dụng web **PHP Laravel 12 + Blade + Tailwind CSS v4**, kiến trúc 3 lớp (`Http` / `Services` / `Repositories` / `Models`) kèm bộ kiểm thử tự động **78 PHPUnit tests**.
- `cgv_cinemas.sql`: Script cơ sở dữ liệu MySQL 8 (`36` bảng + dữ liệu mẫu phim, rạp, phòng, ghế, suất chiếu, khách hàng, nhân viên, voucher).
- `diagrams/Nhom11_CGV_PTTKHDT_SoDo_ChuanFinal.drawio`: Bộ sơ đồ UML chuẩn PTTKHDT gồm 67 sheet (Cơ cấu tổ chức, Quy trình tổng thể, Use Case nghiệp vụ, Activity Swimlane, Use Case hệ thống tổng quát & 6 phân hệ, Lớp phân tích, ERD 19 bảng, Lớp thiết kế, 20 cặp Lớp 3 tầng & Tuần tự).
- `diagrams/PTTK_CGV_Wireframe_GiaoDien.drawio`: Bộ Wireframe giao diện hệ thống (22 sheet từ xác thực Email OTP, trang chủ Desktop/Mobile, đặt vé & VietQR payOS đến vận hành & cấu hình quản trị).
- `diagrams/Nhom11_Huggingface_PTTKHDT.fig`: File thiết kế giao diện Figma (`.fig`).
- `report/`: Hồ sơ tiểu luận (`docx`/`pdf`), bảng phân công & đánh giá đóng góp (`docx`/`pdf`), hướng dẫn cài đặt (`docx`/`pdf`) và slide thuyết trình (`pptx`).
- `run-cgv-web.bat`: Script khởi chạy nhanh ứng dụng trên Windows.

## Chạy project ở local

### Cách 1: Chạy nhanh bằng script (Windows)
Nhấp đúp hoặc chạy:
```bat
run-cgv-web.bat
```

### Cách 2: Chạy thủ công (PHP 8.2+ & Node 20+)
```bash
git clone https://github.com/wiksgods/PTTKHDT.git
cd PTTKHDT/cgv-web
cp .env.example .env
composer install
php artisan key:generate
npm install
npm run build
php artisan migrate:fresh --seed
php artisan serve
```

Mở trình duyệt tại: `http://127.0.0.1:8000` (chi tiết cấu hình MySQL và kiểm thử `php artisan test` xem thêm tại [cgv-web/README.md](cgv-web/README.md)).

## Tài khoản demo (`Mật khẩu: cgv2026demo`)

- **Khách hàng (Gold Member):** `minhanh@gmail.com` (hoặc SĐT `0909123456`)
- **Khách hàng (VIP):** `quocbao@gmail.com` (hoặc SĐT `0912888999`)
- **Khách hàng (Member):** `thuthao@gmail.com` (hoặc SĐT `0987654321`)
- **Nhân viên bán vé (POS):** `nv01@cgv.vn`
- **Nhân viên soát vé QR:** `nv02@cgv.vn`
- **Kế toán rạp:** `nv03@cgv.vn`
- **Quản lý rạp (Admin):** `ql01@cgv.vn`

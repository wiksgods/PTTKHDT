# CGV Cinemas — Hệ thống Quản lý & Đặt vé Xem phim (PHP Laravel 12)

Ứng dụng Web chuẩn **PHP Laravel 12 + Blade + Tailwind CSS v4**, tổ chức theo **kiến trúc 3 lớp (`PL / BLL / DAL / DTO`)** và lược đồ CSDL quan hệ chuẩn hóa cho học phần **Phân tích thiết kế hướng đối tượng (PTTKHĐT)**.

## Cấu trúc thư mục chuẩn 3 lớp

- **Tầng giao tiếp (PL / GUI)**: `app/Http/Controllers/`, `resources/views/`, `resources/css/`, `resources/js/`, `routes/web.php`
- **Tầng nghiệp vụ (BLL / BUS)**: `app/Services/` (`AuthService`, `BookingService`, `OperationsService`, `CinemaAdminService`, `InventoryService`, `PayosService`, `SandboxGatewayService`)
- **Tầng truy cập dữ liệu (DAL / DB)**: `app/Repositories/` (`PhimRepository`, `PhongGheRepository`, `SuatChieuRepository`, `DonHangVeRepository`, `KhachHangRepository`, `BangGiaKhuyenMaiRepository`)
- **Thực thể dữ liệu (DTO / Entity)**: `app/Models/` (`27` Eloquent Models ánh xạ `27` bảng nghiệp vụ của hệ thống)
- **CSDL & Dữ liệu mẫu**: `database/migrations/`, `database/seeders/CgvDatabaseSeeder.php`

---

## Yêu cầu & Chạy nhanh ở local (PHP 8.2+, Composer, Node.js 20+)

> Trên Windows có thể nhấp đúp tệp `../run-cgv-web.bat` ở thư mục gốc repo để tự động thiết lập và khởi chạy với SQLite.

### 1. Chạy với SQLite (nhanh, không cần MySQL)

```bash
copy .env.example .env          # macOS/Linux dùng: cp .env.example .env
composer install
php artisan key:generate
npm install
npm run build
type nul > database\database.sqlite   # macOS/Linux: touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan serve
```

Mở trình duyệt tại: **`http://127.0.0.1:8000`** *(nếu cổng 8000 bận: `php artisan serve --port=8080` → `http://127.0.0.1:8080`)*.

### 2. Chuyển sang MySQL (XAMPP / phpMyAdmin)

1. Khởi động **Apache & MySQL** trong XAMPP, tạo database trống **`cgv_cinemas`** (`utf8mb4_unicode_ci`) hoặc import script `cgv_cinemas.sql`.
2. Mở `.env`, comment dòng `DB_CONNECTION=sqlite` và mở cụm MySQL:
   ```env
   # DB_CONNECTION=sqlite
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=cgv_cinemas
   DB_USERNAME=root
   DB_PASSWORD=
   ```
3. Chạy `php artisan migrate:fresh --seed` (nếu tạo DB trống) rồi `php artisan config:clear && php artisan serve`.

### 3. Kiểm thử tự động

```bash
php artisan test
```

---

## Tài khoản demo kiểm thử (`Mật khẩu: cgv2026demo`)

Màn hình đăng nhập `/auth/login` sử dụng **Email** (khách hàng có thể dùng cả SĐT):

- **Khách hàng (Gold Member):** `minhanh@gmail.com` (hoặc `0909123456`) / `cgv2026demo`
- **Khách hàng (VIP):** `quocbao@gmail.com` (hoặc `0912888999`) / `cgv2026demo`
- **Khách hàng (Member):** `thuthao@gmail.com` (hoặc `0987654321`) / `cgv2026demo`
- **Nhân viên bán vé (POS):** `nv01@cgv.vn` / `cgv2026demo`
- **Nhân viên soát vé QR:** `nv02@cgv.vn` / `cgv2026demo`
- **Kế toán rạp:** `nv03@cgv.vn` / `cgv2026demo`
- **Quản lý rạp (Admin):** `ql01@cgv.vn` / `cgv2026demo`

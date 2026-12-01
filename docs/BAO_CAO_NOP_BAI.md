# BÁO CÁO KẾT QUẢ BÀI TẬP: PHÁT TRIỂN HỆ THỐNG KHO & TÍNH NĂNG NÂNG CAO
**Môn học:** Lập trình Web / Đồ án phát triển ứng dụng Web  
**Công nghệ sử dụng:** PHP thuần (Pure PHP) + MySQL 8.0 + RabbitMQ + Ollama Local AI + Docker  

---

## 1. TỔNG QUAN PHẠM VI HOÀN THÀNH

Dự án đã hoàn thành **100% các yêu cầu cơ bản** và **trọn vẹn 3 tính năng nâng cao** theo đúng đề tài:

| STT | Nhóm tính năng | Trạng thái | Mô tả kết quả đạt được |
|:---:|---|:---:|---|
| **1** | **Cài đặt Ollama** | **HOÀN THÀNH** | Container Docker `ollama` chạy cục bộ (port 11434). Đã tải mô hình `qwen2.5:3b` và `qwen2.5:1.5b`. Bảo mật thông tin tuyệt đối, không gửi dữ liệu ra bên ngoài. |
| **2** | **Bất đồng bộ xử lý MQ** | **HOÀN THÀNH** | Tích hợp **RabbitMQ** (port 5672 & giao diện quản trị 15672). Xử lý hàng đợi `ai_jobs` độc lập với luồng web qua tiến trình nền `report-worker`, tránh lỗi timeout khi AI suy luận hoặc xuất file nặng. Trình duyệt tự động cập nhật kết quả sau mỗi 2.5s (non-blocking). |
| **3** | **RAG LLM địa phương** | **HOÀN THÀNH** | Áp dụng kỹ thuật RAG (Retrieval-Augmented Generation) dựa trên lược đồ `schema_context.md` để LLM chuyển câu hỏi tiếng Việt thành câu lệnh `SELECT` an toàn, chính xác. |
| **4** | **Báo cáo tự động & Xuất PDF** | **HOÀN THÀNH** | Tự động đọc mẫu Markdown, thay thế các marker `<!-- ai-query -->` bằng bảng số liệu thực tế từ database và xuất ra file PDF khổ ngang A4 tải về trực tiếp. |
| **5** | **Tối ưu trải nghiệm (UX)** | **HOÀN THÀNH** | Tích hợp bộ icon **Font Awesome 6**. Ẩn câu lệnh SQL kỹ thuật vào khối thu gọn, Việt hóa toàn bộ tên cột dữ liệu giúp người dùng kho dễ đọc hiểu. |
| **6** | **Nghiệp vụ kho & Phân quyền (RBAC)** | **HOÀN THÀNH** | Đầy đủ quản lý sản phẩm, danh mục, lô, vị trí, nhập/xuất kho, chuyển kho (E3), đảo phiếu (E4), quy trình duyệt 2 bước Maker-Checker (E2) và Sổ biến động kho. |

---

## 2. HƯỚNG DẪN CÀI ĐẶT & KHỞI CHẠY (ĐƠN GIẢN - DỄ THỰC HIỆN)

### Yêu cầu tiên quyết:
- Đã cài đặt phần mềm **Docker Desktop** trên máy tính (đang bật ở trạng thái Running).

### Bước 1: Khởi động toàn bộ hệ thống bằng Docker
Mở PowerShell tại thư mục dự án và chạy duy nhất lệnh sau:
```powershell
docker compose up -d --build
```
Lệnh trên sẽ tự động dựng và chạy 5 container:
1. `php_admin_product_app`: Ứng dụng web PHP (cổng `8090`).
2. `php_admin_product_mysql`: Cơ sở dữ liệu MySQL 8.0 (cổng `3308`).
3. `php_admin_product_rabbitmq`: Hàng đợi RabbitMQ (cổng `5672` & web `15672`).
4. `php_admin_product_ollama`: Máy chủ mô hình AI cục bộ (cổng `11434`).
5. `php_admin_product_report_worker`: Tiến trình nền lắng nghe hàng đợi và xử lý tác vụ AI / xuất PDF.

### Bước 2: Tải mô hình AI cho Ollama (Chỉ làm 1 lần duy nhất)
Chạy lệnh sau để tải mô hình về máy (mô hình hỗ trợ tiếng Việt rất tốt và sinh SQL chuẩn):
```powershell
docker compose exec ollama ollama pull qwen2.5:3b
```
*(Nếu máy cấu hình RAM nhẹ hơn, có thể dùng bản 1.5GB: `docker compose exec ollama ollama pull qwen2.5:1.5b`)*.

### Bước 3: Cấp quyền tài khoản MySQL chỉ đọc cho AI
Chạy script cấp quyền tài khoản `ai_reader`:
```powershell
docker compose exec mysql mysql -uroot -proot_password admin_product_db -e "CREATE USER IF NOT EXISTS 'ai_reader'@'%' IDENTIFIED BY '12345678'; GRANT SELECT ON admin_product_db.categories TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.products TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.units TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.warehouses TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.warehouse_locations TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.product_lots TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.product_prices TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.inventory_documents TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.inventory_lines TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.stock_balances TO 'ai_reader'@'%'; GRANT SELECT ON admin_product_db.stock_movements TO 'ai_reader'@'%'; FLUSH PRIVILEGES;"
```

### Bước 4: (Tùy chọn) Nạp bộ dữ liệu thử nghiệm phong phú
Nạp 500 sản phẩm mẫu, tồn kho và lịch sử nhập xuất:
```powershell
Get-Content database/sample_data/ai_inventory_demo.sql -Raw -Encoding utf8 | docker compose exec -T mysql mysql -uroot -proot_password admin_product_db
```

---

## 3. CHI TIẾT TRIỂN KHAI CÁC TÍNH NĂNG NÂNG CAO

### 3.1. Cài đặt và tích hợp Ollama
- Dịch vụ Ollama chạy độc lập trong container, liên kết với ứng dụng qua mạng nội bộ Docker `http://ollama:11434`.
- Gọi qua endpoint `/api/chat`, tham số `temperature: 0.1` và `format: json` để đảm bảo kết quả trả về luôn là cấu trúc JSON chuẩn xác.

### 3.2. Bất đồng bộ xử lý qua RabbitMQ
- **Nguyên lý:** Khi người dùng gửi câu hỏi AI hoặc bấm tạo báo cáo, web controller không thực thi trực tiếp (tránh bị timeout trình duyệt) mà chỉ tạo một bản ghi job trong MySQL (`status = queued`) và bắn tin nhắn `job_id` vào hàng đợi RabbitMQ `ai_jobs`.
- **Worker chạy ngầm:** Tiến trình `report_worker.php` nhận tin nhắn, chuyển trạng thái sang `running`, gọi Ollama, thực thi SQL, tạo file PDF, rồi chuyển sang `succeeded`.
- **Giao diện người dùng:** Trang web tự động gửi AJAX polling tới `/ai/status?id=...` mỗi 2.5 giây. Khi worker hoàn tất, trang tự động hiển thị bảng kết quả mà người dùng không cần tải lại trang.

### 3.3. RAG LLM địa phương & Bảo mật SQL 2 lớp
- **Cơ chế RAG:** File `app/src/ai/schema_context.md` chứa định nghĩa đầy đủ lược đồ kho, các mối quan hệ `JOIN` (như `stock_balances` $\to$ `warehouse_locations` $\to$ `warehouses`) và quy tắc tính tồn. Ngữ cảnh này được tiêm trực tiếp vào system prompt của Ollama trước khi sinh SQL.
- **Bảo mật 2 lớp nghiêm ngặt:**
  1. *Lớp 1 (Code Validator):* Hàm `ai_validate_select()` chỉ chấp nhận câu lệnh bắt đầu bằng `SELECT`, cấm bình luận (`--`, `/*`), cấm mọi lệnh sửa đổi (`INSERT`, `UPDATE`, `DELETE`, `DROP`), cấm truy cập các bảng hệ thống/người dùng và tự động ép `LIMIT 200`.
  2. *Lớp 2 (Database User):* Câu lệnh SQL do AI sinh ra chỉ được chạy qua tài khoản `ai_reader` ở chế độ `READ ONLY`, không có quyền can thiệp vào các bảng nhạy cảm (`admins`, `roles`, `permissions`).

### 3.4. Báo cáo tự động & Xuất PDF
- Hệ thống hỗ trợ các mẫu báo cáo chuẩn (`ton_kho_theo_kho.md`, `xuat_nhap_thang.md`).
- Worker nhận diện vị trí `<!-- ai-query: ... -->`, chạy truy vấn SQL cố định đã rà soát theo mẫu báo cáo, ánh xạ nhãn cột sang tiếng Việt, rồi dùng **Dompdf** tạo PDF A4 ngang. Báo cáo chuẩn không gọi Ollama để sinh SQL; lỗi truy vấn/render làm job thất bại thay vì hiển thị hoàn thành.
- Người dùng có thể tải trực tiếp file `.pdf` hoặc `.md` từ giao diện web.

---

## 4. CÁC ĐỊA CHỈ TRUY CẬP VÀ TÀI KHOẢN THỬ NGHIỆM

| Hệ thống / Tính năng | Địa chỉ truy cập | Tài khoản thử nghiệm |
| :--- | :--- | :--- |
| **Trang chủ ứng dụng** | [http://localhost:8090](http://localhost:8090) | Admin: `admin` / `admin123`<br>Quản lý: `manager` / `manager123`<br>Nhân viên: `clerk` / `clerk123`<br>Người xem: `viewer` / `viewer123` |
| **Hỏi dữ liệu kho bằng AI** | [http://localhost:8090/ai](http://localhost:8090/ai) | Đăng nhập tài khoản `admin` hoặc `viewer` |
| **Báo cáo & Xuất PDF** | [http://localhost:8090/reports](http://localhost:8090/reports) | Đăng nhập tài khoản `admin` hoặc `viewer` |
| **Quản trị RabbitMQ** | [http://localhost:15672](http://localhost:15672) | `report_worker` / `12345678` |
| **phpMyAdmin** | [http://localhost:8091](http://localhost:8091) | `admin_user` / `admin_password` |

---

## 5. KẾT QUẢ KIỂM THỬ TỰ ĐỘNG (AUTOMATED TEST SUITE)

Hệ thống đi kèm 2 kịch bản kiểm thử tự động, kiểm tra từ giao diện, API đến hàng đợi và quyền truy cập:

1. **Kiểm tra 31 ca kiểm thử nền tảng (Kho, Nhập xuất, Phân quyền RBAC):**
   ```powershell
   python tests/http_smoke.py http://localhost:8090
   ```
   *Kết quả:* **`31 HTTP checks passed.`** (Đạt 31/31 kiểm thử).

2. **Kiểm tra pipeline AI, RabbitMQ, RBAC và Báo cáo:**
   ```powershell
   python tests/test_ai_reports.py
   ```
   *Kết quả:* **`ALL AI & REPORT PIPELINE TESTS PASSED!`** (Đạt 100%).

---

## 6. KẾT LUẬN

Hệ thống đã triển khai thành công mô hình tích hợp trí tuệ nhân tạo cục bộ (Ollama) kết hợp cùng hàng đợi thông điệp (RabbitMQ) và kiến trúc RAG trong một ứng dụng PHP quản lý kho thực tế. Hệ thống vừa đảm bảo tốc độ phản hồi mượt mà cho người dùng thông qua xử lý bất đồng bộ, vừa đảm bảo an toàn dữ liệu doanh nghiệp và bảo mật cơ sở dữ liệu.

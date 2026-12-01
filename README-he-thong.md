# PHP Admin — Quản lý sản phẩm, phân quyền và kho

Source PHP thuần + PDO + MySQL dùng cho bài thực hành lập trình web. Bản mở rộng cung cấp một luồng mẫu từ khai báo kho/giá đến lập phiếu, ghi sổ, xem tồn và in phiếu; sinh viên tiếp tục phát triển theo yêu cầu trong `docs/`.

## 1. Phần đã có trong khung mẫu

- Đăng nhập, danh mục và sản phẩm có hình ảnh; sản phẩm có đơn vị cơ sở và mức tồn tối thiểu.
- Phân trang thực trên database cho sản phẩm, danh mục, lịch sử giá, danh mục kho, tồn kho và phiếu; tìm kiếm/lọc được giữ khi chuyển trang.
- Phân quyền chức năng theo nhóm và ngoại lệ từng tài khoản (`UserPermission`).
- Khai báo đơn vị, kho, vị trí khu/kệ/ô và lô sản phẩm.
- Lịch sử giá nhập/xuất theo khoảng thời gian, kiểm tra chồng khoảng; không lấy giá từ sản phẩm.
- Phiếu nhập/xuất nhiều dòng: nháp → ghi sổ hoặc nháp → hủy; chụp giá và thông tin hàng tại lúc lập phiếu.
- Ghi sổ trong transaction, khóa số dư, ngăn âm tồn và ghi trùng; sổ biến động đối soát được với số dư.
- In phiếu đã ghi sổ từ dữ liệu chụp; đây là phiếu kho nội bộ.
- Dashboard tồn theo đơn vị/kho, sản phẩm chạm hoặc dưới mức tồn tối thiểu và phiếu gần đây.

Đặc tả, sơ đồ dữ liệu và wireframe từng chức năng: [docs/DE_XUAT_MO_RONG.md](docs/DE_XUAT_MO_RONG.md). Bài tập, tiêu chí nghiệm thu và rubric: [docs/BAI_TAP_SINH_VIEN.md](docs/BAI_TAP_SINH_VIEN.md).

## 2. Chạy lần đầu

Yêu cầu Docker Desktop hoặc Docker Engine có Compose. Database dùng MySQL 8.0.16 trở lên để thực thi các ràng buộc `CHECK` trong schema.

Kiểm tra `.env` ở thư mục gốc. Cấu hình mẫu dùng:

| Biến | Giá trị mẫu / ý nghĩa |
|---|---|
| `APP_URL` | `http://localhost:8090` |
| `DB_HOST` | `mysql` — tên service trong mạng Docker |
| `DB_PORT` | `3306` bên trong Docker; cổng host của MySQL là `3308` |
| `DB_DATABASE` | `admin_product_db` |
| `DB_USERNAME`, `DB_PASSWORD` | Tài khoản ứng dụng trong `.env` |
| `DB_ROOT_PASSWORD` | Mật khẩu root dùng khi tạo database |
| `SESSION_NAME` | Tên cookie session |
| `UPLOAD_MAX_SIZE` | `2097152` byte, tương đương 2 MB |

`database/init.sql` khai báo database mẫu `admin_product_db`. Nếu đổi tên database, phải sửa tương ứng trong script cài mới và `.env`.

```bash
docker compose up -d --build
docker compose logs mysql
```

Đợi MySQL khởi tạo xong trước khi đăng nhập:

- Trang quản trị: [http://localhost:8090](http://localhost:8090).
- phpMyAdmin: [http://localhost:8091](http://localhost:8091), server `mysql`, tài khoản ứng dụng trong `.env`.

Các tài khoản sau chỉ phục vụ dữ liệu minh họa của **cài mới**:

| Tài khoản | Mật khẩu mẫu | Nhóm | Khả năng chính |
|---|---|---|---|
| `admin` | `admin123` | ADMIN | Tất cả quyền của khung mẫu |
| `clerk` | `clerk123` | STOCK_CLERK | Xem, lập/hủy nháp nhập xuất, in; không ghi sổ |
| `manager` | `manager123` | STOCK_MANAGER | Xem, quản lý danh mục kho, ghi sổ và in; không lập phiếu |
| `viewer` | `viewer123` | VIEWER | Xem dashboard, sản phẩm, danh mục, tồn và phiếu; không sửa/in |

Các nhóm/quyền được lưu trong database, có thể thay đổi ở `/access`. Tên `admin` không tạo cơ chế bỏ qua phân quyền.

## 3. Nâng cấp database cũ, giữ dữ liệu

Áp dụng mục này khi đã chạy phiên bản chỉ có `admins`, `categories`, `products` và volume MySQL đã tồn tại. Docker chỉ chạy `init.sql` khi thư mục dữ liệu MySQL còn trống; khởi động lại container không nâng cấp schema.

1. Dừng thao tác ghi trên ứng dụng; khởi động MySQL nếu cần:

   ```bash
   docker compose up -d mysql
   ```

2. Sao lưu ra file riêng trước khi chạy migration. Lệnh đọc mật khẩu từ môi trường của container:

   ```bash
   docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --single-transaction "$MYSQL_DATABASE"' > backup-before-001.sql
   ```

3. Thử trên bản sao trước, rồi chạy **một lần** trên database cũ:

   ```bash
   docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE"' < database/migrations/001_inventory_access.sql
   ```

4. Kiểm tra dấu migration và dữ liệu gốc đã được lưu để đối chiếu:

   ```bash
   docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "SELECT * FROM schema_migrations; SELECT * FROM legacy_product_stock_prices;"'
   docker compose up -d --build
   ```

Migration tạo lịch sử giá nhập và xuất từ giá cũ, tạo phiếu nhập số dư đầu `OPENING-MIGRATION-001`, dòng sổ biến động và số dư kho MAIN/DEFAULT/lô NOLOT. Bản gốc số lượng/giá được giữ trong `legacy_product_stock_prices` trước khi bỏ hai cột `quantity`, `unit_price` khỏi `products`.

Giá cũ được dùng cho cả hai loại giá ban đầu là giả định chuyển đổi, không chứng minh đó là giá vốn. Các tài khoản `admins` cũ nhận nhóm ADMIN để giữ quyền quản trị; hãy rà lại và phân nhóm sau nâng cấp. Migration không thêm tài khoản clerk/manager/viewer vào dữ liệu cũ.

MySQL DDL tự commit. Nếu script lỗi giữa chừng, không coi toàn bộ migration đã rollback và không chạy lại ngay; xem lỗi, kiểm tra schema, xử lý trên bản sao hoặc khôi phục từ bản sao lưu. Không xóa volume để nâng cấp database có dữ liệu cần giữ. Không đưa file sao lưu chứa dữ liệu cá nhân lên kho mã nguồn.

## 4. Luồng thao tác mẫu

1. Vào **Danh mục kho**, tạo đơn vị, kho và vị trí. Vị trí gồm khu, kệ, ô; lô sản phẩm được quản lý riêng.
2. Tạo sản phẩm, chọn đơn vị cơ sở và mức tồn tối thiểu. Sản phẩm mới tự có lô `NOLOT`; tạo thêm lô có hạn dùng khi cần.
3. Vào **Giá theo thời gian**, tạo giá nhập và giá xuất có hiệu lực tại ngày dự kiến lập phiếu.
4. Đăng nhập `clerk`, lập phiếu nhập nháp, chọn sản phẩm/vị trí/lô và số lượng.
5. Đăng nhập `manager`, xem rồi ghi sổ phiếu nhập. Kiểm tra tồn tăng ở đúng vị trí/lô.
6. Lập và ghi sổ phiếu xuất theo luồng tương tự. Xuất vượt tồn hoặc lô đã quá hạn sẽ bị từ chối toàn phiếu.
7. Với quyền in, mở phiếu đã ghi sổ và chọn **In phiếu**; có thể lưu PDF từ hộp thoại in của trình duyệt.

Mọi đơn giá được server lấy từ bảng lịch sử theo loại phiếu/ngày phiếu. Phiếu nháp chưa đổi tồn; ghi sổ giữ nguyên giá đã chụp lúc lập nháp. Phiếu đã ghi sổ bất biến, phiếu nháp sai phải hủy và tạo lại.

Khoảng giá dùng `[valid_from, valid_to)`, cho phép hai khoảng tiếp giáp. Giao diện mẫu chỉ thêm khoảng mới, chưa sửa/xóa/đóng khoảng đã lưu. Một khoảng không có ngày kết thúc sẽ chặn mọi khoảng về sau cùng sản phẩm/loại giá. Để thử nhiều mức giá liên tiếp, dùng sản phẩm mới và đặt ngày kết thúc hữu hạn ngay khi tạo giá. Giá chuyển từ sản phẩm cũ là khoảng mở; đóng/mở lịch giá nguyên tử là bài tập mở rộng.

Số lượng là số nguyên theo đơn vị cơ sở. Sau khi sản phẩm có dòng phiếu, không đổi đơn vị cơ sở. Ngày phiếu không ở tương lai; lùi ngày dùng để chọn giá, không tái tính tồn lịch sử — ghi sổ luôn xét số dư hiện tại.

## 5. Route và quyền

Tất cả route nghiệp vụ cần đăng nhập. POST thay đổi dữ liệu cần CSRF; ẩn nút không thay thế kiểm tra quyền ở server.

| Route | Phương thức / chức năng | Quyền |
|---|---|---|
| `/login` | GET/POST đăng nhập | Công khai |
| `/logout` | POST đăng xuất, cần CSRF | Đã đăng nhập |
| `/dashboard` | GET dashboard | `dashboard.view` |
| `/products` | GET tìm kiếm/lọc/phân trang | `products.view` |
| `/products/create`, `/products/edit?id=…` | GET/POST tạo/sửa | `products.manage` |
| `/products/delete` | POST xóa sản phẩm chưa có dữ liệu tham chiếu | `products.manage` |
| `/categories` | GET danh mục sản phẩm | `categories.view` |
| `/categories/create`, `/categories/edit?id=…`, `/categories/delete` | Tạo/sửa; POST xóa | `categories.manage` |
| `/warehouse-catalog?tab=warehouses\|locations\|lots\|units` | GET xem / POST thêm danh mục kho | `warehouse.manage` |
| `/prices` | GET lịch sử / POST tạo khoảng giá | GET: `prices.view`; POST: thêm `prices.manage` |
| `/inventory` | GET tồn theo sản phẩm/kho/vị trí/lô | `inventory.view` |
| `/documents` | GET danh sách phiếu | `documents.view` |
| `/documents/create?type=receipt` | GET/POST lập phiếu nhập | `receipts.create` |
| `/documents/create?type=issue` | GET/POST lập phiếu xuất | `issues.create` |
| `/documents/show?id=…` | GET chi tiết phiếu | `documents.view` |
| `/documents/post` | POST ghi sổ | `receipts.post` hoặc `issues.post` theo loại phiếu |
| `/documents/cancel` | POST hủy nháp | `receipts.create` hoặc `issues.create` theo loại phiếu |
| `/documents/print?id=…` | GET in phiếu đã ghi sổ | `documents.view` và `documents.print` |
| `/access` | GET xem / POST lưu nhóm và ngoại lệ | `access.manage` |

Thứ tự quyết định quyền: **Từ chối riêng > Cho phép riêng > Hợp quyền các nhóm > Từ chối mặc định**. Chọn “Kế thừa nhóm” xóa ngoại lệ tài khoản. Thay đổi áp dụng từ request tiếp theo; không cần đăng nhập lại. Mẫu chặn người thao tác tự thu hồi `access.manage` và giữ người quản lý phân quyền.

## 6. Cấu trúc chính

```text
app/public/index.php                Router và xử lý request
app/public/assets/                  CSS, JavaScript, định dạng in
app/src/                            PDO, xác thực, quyền, repository/nghiệp vụ
app/views/                          Giao diện sản phẩm, kho, giá, phiếu, phân quyền
database/init.sql                   Schema + dữ liệu demo cho cài mới
database/migrations/001_inventory_access.sql
                                    Nâng cấp database ba bảng cũ, chạy một lần
docs/DE_XUAT_MO_RONG.md              Đặc tả và giao diện mẫu
docs/BAI_TAP_SINH_VIEN.md            Bài thực hành và tiêu chí nghiệm thu
```

Tài khoản vẫn nằm trong `admins`; RBAC dùng `roles`, `permissions`, `user_roles`, `role_permissions`, `user_permissions`. Tồn dùng `stock_balances` theo khóa sản phẩm/vị trí/lô; mọi thay đổi tồn qua `inventory_documents`, `inventory_lines`, `stock_movements`. Giá nằm trong `product_prices`.

## 7. Kiểm tra và hướng phát triển

Chạy dịch vụ trước, sau đó chạy bộ kiểm thử từ thư mục gốc. Máy host cần Python 3 cho bước chuẩn bị schema thử:

```bash
docker compose up -d --build
sh tests/run.sh
```

`tests/run.sh` tạo hoặc dùng lại duy nhất database `admin_product_test`, cấp quyền cho tài khoản ứng dụng hiện có, chỉ nạp schema khi database thử chưa có bảng. Script không xóa/reset database; bộ kiểm thử tích hợp dùng fixture riêng và dọn dữ liệu do nó tạo, sau đó kiểm tra cú pháp các file PHP. `tests/integration.php` từ chối chạy ngoài CLI hoặc khi `DB_DATABASE` khác chính xác `admin_product_test`.

Kiểm tra HTTP đọc trang và chặn request trái quyền trên bản cài mới còn nguyên tài khoản demo:

```bash
python3 tests/http_smoke.py
```

Có thể truyền URL khác ở đối số đầu. Script HTTP đăng nhập các tài khoản mẫu để đọc màn hình và thử request bị cấm, không tạo hoặc ghi sổ phiếu. Các phép thử cạnh tranh bằng hai session/kết nối độc lập và ca thao tác in từ trình duyệt nằm trong [bài thực hành](docs/BAI_TAP_SINH_VIEN.md).

Các điểm chưa có trong mẫu: quyền theo từng kho, tạo/khóa tài khoản, thêm nhóm từ giao diện, tách người lập/người duyệt, chuyển kho, trả hàng/đảo phiếu, kiểm kê, quy đổi đơn vị, giá vốn FIFO/bình quân, thuế/công nợ và nhật ký nghiệp vụ đầy đủ. Không có chỉ số giá trị tồn kế toán khi chưa triển khai phương pháp giá vốn.

Nếu không kết nối MySQL, kiểm tra log service và `DB_HOST=mysql`. Nếu database đang có volume nhưng thiếu bảng mới, làm theo mục migration thay vì chạy lại `init.sql`. Nếu trùng cổng, đổi cổng phía host trong `docker-compose.yml`; không đổi cổng nội bộ MySQL `3306` trong cấu hình ứng dụng.

## 8. Hỏi dữ liệu bằng AI và báo cáo PDF

Bản mở rộng có Ollama local, truy vấn RAG từ schema, RabbitMQ worker bất đồng bộ, trang hỏi dữ liệu và báo cáo Markdown/PDF. Đọc hướng dẫn đầy đủ ở [docs/AI_RABBITMQ_REPORTS.md](docs/AI_RABBITMQ_REPORTS.md) trước khi bật.

Các bước nhanh: bổ sung biến AI/RabbitMQ trong `.env`, `docker compose up -d --build`, tải model `docker compose exec ollama ollama pull qwen2.5:3b`, sau đó cấp quyền SELECT riêng cho tài khoản AI bằng `sh database/grant_ai_reader.sh`. Database cũ cần áp dụng lần lượt migration `002_ai_reports.sql` và `003_report_features.sql` sau migration 001. Tài liệu hướng dẫn có lệnh backup, nâng cấp và xử lý lỗi.

Trang `/ai` chỉ thực thi SELECT qua MySQL user chỉ đọc, allowlist bảng và giới hạn kết quả/thời gian; không dùng SQL do mô hình sinh để thay đổi dữ liệu. Trang `/reports` lọc theo kho/nhóm hàng/đơn vị/kỳ, so sánh kỳ, cảnh báo tồn thấp, tạo biểu đồ PDF một trang và xuất Markdown/CSV. Lịch sử cho phép chạy lại/chia sẻ; lịch tháng gửi email qua SMTP nếu được cấu hình. `report-scheduler` chạy lịch và dọn tệp sau số ngày đặt ở `REPORT_RETENTION_DAYS` (mặc định 30). Dữ liệu thử quy mô lớn: `database/sample_data/ai_inventory_demo.sql` (chạy một lần trên database phát triển sau migration).

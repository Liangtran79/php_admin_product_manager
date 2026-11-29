# Gói tài liệu thực hành cho sinh viên

Gói này đi kèm source repository PHP Admin quản lý sản phẩm và kho. Tài liệu hướng dẫn chi tiết bằng tiếng Việt; không chứa `.env` hay mật khẩu thật.

## Thứ tự đọc

1. `README.md` của repository: cài hệ thống, đăng nhập và luồng nghiệp vụ kho.
2. `docs/DE_XUAT_MO_RONG.md`: yêu cầu chức năng, giao diện mẫu, business rules và quyền.
3. `docs/BAI_TAP_SINH_VIEN.md`: bài tập, tiêu chí nghiệm thu và nội dung sinh viên cần nộp.
4. `docs/AI_RABBITMQ_REPORTS.md`: cài Ollama/RabbitMQ, RAG-to-SQL, worker bất đồng bộ, báo cáo Markdown/PDF và giới hạn an toàn.

## Chuẩn bị buổi thực hành AI

- Cài Docker Desktop/Engine Compose và chuẩn bị đủ dung lượng cho Ollama model.
- Sao chép `.env.example` thành `.env`, tự đặt mật khẩu riêng; không gửi/commit `.env`.
- Chạy `docker compose up -d --build`, pull model theo tài liệu AI, rồi cấp tài khoản MySQL chỉ đọc bằng `sh database/grant_ai_reader.sh`.
- Nạp `database/sample_data/ai_inventory_demo.sql` vào database phát triển sau khi migration hoàn tất. Mẫu này tạo 500 sản phẩm và dữ liệu nhập/xuất cân đối; chỉ import một lần.
- Đăng nhập bằng tài khoản demo của cài mới. Kiểm tra quyền ở `/access`, hỏi dữ liệu ở `/ai` và tạo báo cáo ở `/reports`.

## Các tệp hỗ trợ đi kèm

- `database/migrations/002_ai_reports.sql`: schema queue job và quyền AI/báo cáo cho database đã nâng cấp qua migration 001.
- `database/grant_ai_reader.sh`: cấp SELECT theo bảng cho tài khoản chạy SQL do Ollama sinh.
- `database/sample_data/ai_inventory_demo.sql`: dữ liệu thử quy mô lớn.
- `reports/templates/`: hai mẫu Markdown thực thi truy vấn.
- `app/src/ai/schema_context.md`: schema context dùng cho retrieval.

Sinh viên không nên chạy migration trên database thật hoặc dùng tài khoản có quyền ghi để thực thi SQL AI. Xem hướng dẫn AI để biết giới hạn SELECT, quyền database và cách đối chiếu kết quả với màn hình kho.

<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/permission_repository.php';
require_once __DIR__ . '/../src/category_repository.php';
require_once __DIR__ . '/../src/product_repository.php';
require_once __DIR__ . '/../src/price_repository.php';
require_once __DIR__ . '/../src/warehouse_repository.php';
require_once __DIR__ . '/../src/inventory_repository.php';
require_once __DIR__ . '/../src/ai_service.php';
require_once __DIR__ . '/../src/report_service.php';

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';
function view(string $view, array $data = []): void {
    extract($data);
    require __DIR__ . '/../views/layouts/header.php';
    require __DIR__ . '/../views/' . $view . '.php';
    require __DIR__ . '/../views/layouts/footer.php';
}
function home_path(): string {
    foreach (['/dashboard'=>'dashboard.view','/inventory'=>'inventory.view','/documents'=>'documents.view','/products'=>'products.view',
        '/categories'=>'categories.view','/prices'=>'prices.view','/warehouse-catalog'=>'warehouse.manage','/access'=>'access.manage',
        '/ai'=>'ai.ask','/reports'=>'reports.view'] as $route=>$permission) {
        if (can($permission)) return $route;
    }
    return '/dashboard';
}
function saved(string $message, string $path): void { $_SESSION['flash'] = $message; redirect($path); }
function find_document_or_404(int $id): array {
    $document = document_find($id);
    if (!$document) { http_response_code(404); exit('Không tìm thấy phiếu.'); }
    return $document;
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = (int)($_GET['per_page'] ?? 20);
$perPage = in_array($perPage, [10,20,50], true) ? $perPage : 20;
$actorId = (int)($_SESSION['admin_id'] ?? 0);
try {
    switch ($path) {
        case '/': require_admin(); redirect(home_path()); break;
        case '/login':
            $error = '';
            if (is_post()) {
                verify_csrf(); $result = admin_login(trim($_POST['username'] ?? ''), $_POST['password'] ?? '');
                if ($result['success']) redirect(home_path());
                $error = $result['message'];
            }
            view('auth/login',['title'=>'Đăng nhập quản trị kho','error'=>$error]); break;
        case '/logout': require_post(); verify_csrf(); admin_logout(); break;
        case '/dashboard':
            require_permission('dashboard.view');
            view('dashboard/index',['title'=>'Tổng quan tồn kho','summary'=>inventory_dashboard(),'productCount'=>product_count()]); break;
        case '/categories':
            require_permission('categories.view'); $result = category_paginate($page,$perPage);
            view('categories/index',['title'=>'Danh mục sản phẩm','categories'=>$result['items'],'result'=>$result]); break;
        case '/categories/create':
        case '/categories/edit':
            require_permission('categories.manage');
            $editing = $path === '/categories/edit'; $category = $editing ? category_find((int)($_GET['id'] ?? 0)) : null;
            if ($editing && !$category) { http_response_code(404); exit('Không tìm thấy danh mục.'); }
            $error = '';
            if (is_post()) {
                verify_csrf(); $name = trim($_POST['name'] ?? '');
                $nameLength = preg_match_all('/./us',$name);
                if ($nameLength === false || $nameLength < 1 || $nameLength > 150) $error = 'Tên danh mục cần từ 1 đến 150 ký tự UTF-8.';
                else {
                    if ($editing) category_update((int)$category['id'],$name,trim($_POST['description'] ?? ''),isset($_POST['status'])?1:0);
                    else category_create($name,trim($_POST['description'] ?? ''),isset($_POST['status'])?1:0);
                    saved('Đã lưu danh mục.','/categories');
                }
                if ($editing) $category = array_merge($category,$_POST,['status'=>isset($_POST['status'])?1:0]);
            }
            view('categories/' . ($editing?'edit':'create'),['title'=>$editing?'Sửa danh mục':'Thêm danh mục','category'=>$category,'error'=>$error]); break;
        case '/categories/delete':
            require_permission('categories.manage'); require_post(); verify_csrf();
            category_delete((int)($_POST['id'] ?? 0)); saved('Đã xóa danh mục.','/categories'); break;
        case '/products':
            require_permission('products.view'); $keyword = trim($_GET['keyword'] ?? ''); $categoryId = (int)($_GET['category_id'] ?? 0);
            view('products/index',['title'=>'Sản phẩm','result'=>product_paginate($keyword,$categoryId,$page,$perPage),
                'categories'=>category_all(),'keyword'=>$keyword,'categoryId'=>$categoryId]); break;
        case '/products/create':
        case '/products/edit':
            require_permission('products.manage'); $editing = $path === '/products/edit';
            $product = $editing ? product_find((int)($_GET['id'] ?? 0)) : [];
            if ($editing && !$product) { http_response_code(404); exit('Không tìm thấy sản phẩm.'); }
            $old = $product; $errors = [];
            if (is_post()) {
                verify_csrf(); $old = array_merge($product,$_POST,['status'=>isset($_POST['status'])?1:0]); $errors = product_validate($_POST);
                if (!$errors) {
                    $newImage = null;
                    try {
                        $newImage = upload_product_image($_FILES['image'] ?? []);
                        $data = product_data($_POST,$newImage ?: ($product['image_path'] ?? null));
                        if ($editing) product_update((int)$product['id'],$data); else product_create($data);
                        if ($newImage && $editing) delete_product_image($product['image_path']);
                        saved('Đã lưu sản phẩm. Tồn và giá được quản lý riêng.','/products');
                    } catch (Throwable $e) {
                        if ($newImage) delete_product_image($newImage);
                        if ($e instanceof PDOException) $errors[] = 'Không thể lưu. Kiểm tra SKU trùng hoặc dữ liệu liên quan.';
                        else $errors[] = $e->getMessage();
                    }
                }
            }
            view('products/' . ($editing?'edit':'create'),['title'=>$editing?'Sửa sản phẩm':'Thêm sản phẩm','old'=>$old,'errors'=>$errors,
                'categories'=>category_all(),'units'=>db()->query('SELECT * FROM units ORDER BY name')->fetchAll()]); break;
        case '/products/delete':
            require_permission('products.manage'); require_post(); verify_csrf(); $product = product_find((int)($_POST['id'] ?? 0));
            if ($product) { product_delete((int)$product['id']); delete_product_image($product['image_path']); }
            saved('Đã xóa sản phẩm.','/products'); break;
        case '/inventory':
            require_permission('inventory.view'); $filters = ['keyword'=>trim($_GET['keyword'] ?? ''),'warehouse_id'=>(int)($_GET['warehouse_id'] ?? 0)];
            view('inventory/index',['title'=>'Tồn kho theo kho / vị trí / lô','result'=>inventory_paginate($filters,$page,$perPage),
                'filters'=>$filters,'warehouses'=>inventory_warehouses()]); break;
        case '/stock-movements':
            require_permission('inventory.view');
            $filters = [
                'keyword' => trim($_GET['keyword'] ?? ''),
                'warehouse_id' => (int)($_GET['warehouse_id'] ?? 0),
                'date_from' => trim($_GET['date_from'] ?? ''),
                'date_to' => trim($_GET['date_to'] ?? ''),
            ];
            view('inventory/movements', [
                'title' => 'Sổ biến động kho',
                'result' => stock_movements_paginate($filters, $page, $perPage),
                'filters' => $filters,
                'warehouses' => inventory_warehouses(),
            ]); break;
        case '/documents':
            require_permission('documents.view'); $filters = ['keyword'=>trim($_GET['keyword'] ?? ''),'type'=>$_GET['type'] ?? '','status'=>$_GET['status'] ?? ''];
            view('documents/index',['title'=>'Phiếu nhập / xuất kho','result'=>document_paginate($filters,$page,$perPage),'filters'=>$filters]); break;
        case '/documents/create':
            $type = is_post() ? ($_POST['document_type'] ?? '') : ($_GET['type'] ?? 'receipt');
            require_permission(document_permission($type,'create')); $errors = []; $old = ['document_type'=>$type,'document_date'=>date('Y-m-d\\TH:i')];
            if (is_post()) {
                verify_csrf(); $old = $_POST;
                try { $id = document_create($_POST,$actorId); saved('Đã tạo phiếu nháp. Tồn kho chưa thay đổi.','/documents/show?id=' . $id); }
                catch (InvalidArgumentException $e) { $errors[] = $e->getMessage(); }
            }
            view('documents/create',['title'=>'Lập phiếu ' . ($type==='receipt'?'nhập':'xuất'),'options'=>document_form_options(),'old'=>$old,'errors'=>$errors]); break;
        case '/documents/transfer':
            require_permission('issues.create'); require_permission('receipts.create');
            $errors = []; $old = ['document_date'=>date('Y-m-d\\TH:i'),'partner_name'=>'Nội bộ công ty','lines'=>[['quantity'=>1]]];
            if (is_post()) {
                verify_csrf(); $old = $_POST;
                try {
                    $res = transfer_create($_POST, $actorId);
                    saved('Đã tạo cặp phiếu chuyển kho (' . $res['issue_number'] . ' & ' . $res['receipt_number'] . '). Vui lòng trình duyệt.', '/documents/show?id=' . $res['issue_id']);
                } catch (InvalidArgumentException $e) { $errors[] = $e->getMessage(); }
            }
            view('documents/transfer', ['title'=>'Lập phiếu chuyển kho nội bộ', 'options'=>document_form_options(), 'warehouses'=>inventory_warehouses(), 'old'=>$old, 'errors'=>$errors]); break;
        case '/documents/show':
            require_permission('documents.view');
            view('documents/show',['title'=>'Chi tiết phiếu','document'=>find_document_or_404((int)($_GET['id'] ?? 0)),'actorId'=>$actorId]); break;
        case '/documents/submit':
            require_admin(); require_post(); verify_csrf(); $id = (int)($_POST['id'] ?? 0);
            document_submit($id, $actorId); saved('Đã trình duyệt phiếu. Phiếu đang ở trạng thái chờ duyệt.', '/documents/show?id=' . $id); break;
        case '/documents/return':
            require_admin(); require_post(); verify_csrf(); $id = (int)($_POST['id'] ?? 0); $reason = trim($_POST['return_reason'] ?? '');
            document_return($id, $actorId, $reason); saved('Đã trả lại phiếu về trạng thái nháp.', '/documents/show?id=' . $id); break;
        case '/documents/reverse':
            require_admin(); require_post(); verify_csrf(); $id = (int)($_POST['id'] ?? 0);
            $newId = document_reverse($id, $actorId); saved('Đã lập phiếu đảo/trả hàng nháp từ chứng từ gốc.', '/documents/show?id=' . $newId); break;
        case '/documents/post':
            require_admin(); require_post(); verify_csrf(); $id = (int)($_POST['id'] ?? 0);
            document_post($id,$actorId); saved('Đã ghi sổ phiếu và cập nhật tồn kho.','/documents/show?id=' . $id); break;
        case '/documents/cancel':
            require_admin(); require_post(); verify_csrf(); $id = (int)($_POST['id'] ?? 0);
            document_cancel($id,$actorId); saved('Đã hủy phiếu.','/documents/show?id=' . $id); break;
        case '/documents/print':
            require_permission('documents.print'); $document = find_document_or_404((int)($_GET['id'] ?? 0));
            if ($document['status'] !== 'posted') throw new InvalidArgumentException('Chỉ được in phiếu đã ghi sổ.');
            view('documents/print',['title'=>'In ' . $document['number'],'document'=>$document]); break;
        case '/prices':
            require_permission('prices.view'); $error = ''; $old = []; $productId = (int)($_GET['product_id'] ?? 0);
            if (is_post()) {
                require_permission('prices.manage'); verify_csrf(); $old = $_POST;
                try { price_create($_POST,$actorId); saved('Đã thêm khoảng giá.','/prices?product_id=' . (int)$_POST['product_id']); }
                catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
            }
            view('prices/index',['title'=>'Giá sản phẩm theo thời gian','result'=>price_paginate($productId,$page,$perPage),
                'products'=>warehouse_options()['products'],'productId'=>$productId,'error'=>$error,'old'=>$old]); break;
        case '/warehouse-catalog':
            require_permission('warehouse.manage'); $tab = $_GET['tab'] ?? 'warehouses'; $old = []; $error = '';
            if (!isset(warehouse_tabs()[$tab])) throw new InvalidArgumentException('Danh mục kho không tồn tại.');
            if (is_post()) {
                verify_csrf(); $old = $_POST;
                try { warehouse_create($tab,$_POST); saved('Đã thêm danh mục kho.','/warehouse-catalog?tab=' . $tab); }
                catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
                catch (PDOException $e) { $error = 'Mã bị trùng hoặc kho/sản phẩm liên quan không tồn tại.'; }
            }
            view('warehouse/index',['title'=>'Danh mục kho, vị trí, lô, đơn vị','tab'=>$tab,'result'=>warehouse_paginate($tab,$page,$perPage),
                'options'=>warehouse_options(),'error'=>$error,'old'=>$old]); break;
        case '/access':
            require_permission('access.manage'); $error = '';
            if (is_post()) {
                verify_csrf();
                try { access_save($_POST,$actorId); saved('Đã cập nhật phân quyền.','/access?user_id=' . (int)($_POST['user_id'] ?? 0) . '&role_id=' . (int)($_POST['role_id'] ?? 0)); }
                catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
            }
            view('access/index',['title'=>'Phân quyền nhóm và người dùng','access'=>access_data((int)($_GET['user_id'] ?? 0),(int)($_GET['role_id'] ?? 0)),'error'=>$error,'message'=>'']); break;
        case '/ai':
            require_permission('ai.ask');
            $errors = [];
            if (is_post()) {
                verify_csrf();
                $question = trim($_POST['question'] ?? '');
                if ($question === '') {
                    $errors[] = 'Vui lòng nhập câu hỏi cần tra cứu dữ liệu.';
                } elseif (mb_strlen($question) > 500) {
                    $errors[] = 'Câu hỏi không được vượt quá 500 ký tự.';
                } else {
                    $jobId = ai_job_create($actorId, 'question', ['question' => $question]);
                    ai_queue_publish($jobId);
                    saved('Đã gửi câu hỏi vào hàng đợi AI.', '/ai?job_id=' . urlencode($jobId));
                }
            }
            $jobId = trim($_GET['job_id'] ?? '');
            $currentJob = $jobId !== '' ? ai_job_find($jobId, $actorId) : null;
            $recentJobs = ai_jobs_for_user($actorId, 'question', 15);
            view('ai/index', [
                'title' => 'Hỏi dữ liệu kho bằng AI',
                'currentJob' => $currentJob,
                'recentJobs' => $recentJobs,
                'errors' => $errors,
            ]); break;
        case '/ai/status':
            require_admin();
            header('Content-Type: application/json; charset=utf-8');
            $id = trim($_GET['id'] ?? '');
            $job = $id !== '' ? ai_job_find($id) : null;
            $canView = false;
            if ($job && $job['job_type'] === 'report') {
                $canView = permission_for_user($actorId, 'reports.view') && report_job_visible_to_user($job, $actorId);
            } elseif ($job && $job['job_type'] === 'question') {
                $canView = permission_for_user($actorId, 'ai.ask') && (int)$job['user_id'] === $actorId;
            }
            if (!$job || !$canView) {
                http_response_code(404);
                echo json_encode(['error' => 'Không tìm thấy tác vụ hoặc bạn không có quyền xem.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode([
                'id' => $job['id'],
                'type' => $job['job_type'],
                'status' => $job['status'],
                'result_json' => $job['result_json'],
                'result_markdown' => $job['result_markdown'],
                'error_message' => $job['error_message'],
                'created_at' => $job['created_at'],
                'started_at' => $job['started_at'],
                'finished_at' => $job['finished_at'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        case '/reports':
            require_permission('reports.view');
            $errors = [];
            $templates = [
                [
                    'slug' => 'ton_kho_theo_kho',
                    'title' => 'Báo cáo tổng hợp tồn kho theo kho & đơn vị',
                    'description' => 'Tổng hợp số lượng tồn hiện tại theo từng kho hàng và đơn vị tính, chỉ lấy các mặt hàng đang có số dư dương.',
                ],
                [
                    'slug' => 'xuat_nhap_thang',
                    'title' => 'Báo cáo nhập xuất theo kỳ',
                    'description' => 'Chi tiết theo ngày, so sánh kỳ liền trước và tổng hợp theo đơn vị.',
                ],
            ];
            $filters = report_filters_normalize($_GET);
            if (is_post()) {
                require_post();
                verify_csrf();
                try {
                    $action = trim($_POST['action'] ?? 'generate');
                    if ($action === 'delete_schedule') {
                        $scheduleId = filter_var($_POST['schedule_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                        if ($scheduleId === false) throw new InvalidArgumentException('Lịch báo cáo không hợp lệ.');
                        report_schedule_delete((int)$scheduleId, $actorId);
                        saved('Đã xóa lịch báo cáo định kỳ.', '/reports');
                    }

                    if ($action === 'rerun') {
                        $source = ai_job_find(trim($_POST['source_job_id'] ?? ''), $actorId);
                        if (!$source || $source['job_type'] !== 'report') throw new InvalidArgumentException('Không tìm thấy báo cáo của bạn để chạy lại.');
                        $templateSlug = $source['payload']['template'] ?? '';
                        $filters = report_filters_normalize($source['payload']['filters'] ?? []);
                        $recipients = array_values(array_filter(array_map('intval', $source['payload']['recipients'] ?? []), static fn($id) => permission_for_user($id, 'reports.view')));
                    } else {
                        $templateSlug = trim($_POST['template'] ?? 'ton_kho_theo_kho');
                        $filters = report_filters_normalize($_POST);
                        $recipients = report_recipients_normalize($_POST['recipient_ids'] ?? [], $actorId);
                    }
                    if (!in_array($templateSlug, array_column($templates, 'slug'), true)) {
                        throw new InvalidArgumentException('Mẫu báo cáo không hợp lệ.');
                    }

                    if ($action === 'schedule_create') {
                        $day = filter_var($_POST['run_day'] ?? '', FILTER_VALIDATE_INT);
                        if ($day === false) throw new InvalidArgumentException('Ngày chạy định kỳ không hợp lệ.');
                        report_schedule_create($actorId, $templateSlug, $filters, $recipients, (int)$day);
                        saved('Đã tạo lịch báo cáo hàng tháng. Hệ thống sẽ chạy vào ngày đã chọn và gửi email nếu SMTP được cấu hình.', '/reports');
                    }

                    $payload = ['template'=>$templateSlug,'filters'=>$filters,'recipients'=>$recipients];
                    $jobId = ai_job_create($actorId, 'report', $payload);
                    ai_queue_publish($jobId);
                    saved($action === 'rerun' ? 'Đã xếp lại báo cáo vào hàng đợi.' : 'Đã đưa yêu cầu xuất báo cáo vào hàng đợi.', '/reports?job_id=' . urlencode($jobId));
                } catch (InvalidArgumentException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            $jobId = trim($_GET['job_id'] ?? '');
            $currentJob = null;
            if ($jobId !== '') {
                $candidate = ai_job_find($jobId);
                if ($candidate && report_job_visible_to_user($candidate, $actorId)) $currentJob = $candidate;
            }
            $recentJobs = report_jobs_for_user($actorId, 30);
            $filterOptions = report_filter_options();
            $reportUsers = report_users_with_access($actorId);
            $schedules = report_schedules_for_user($actorId);
            view('reports/index', [
                'title' => 'Báo cáo tự động & Xuất PDF',
                'templates' => $templates,
                'currentJob' => $currentJob,
                'recentJobs' => $recentJobs,
                'errors' => $errors,
                'filters' => $filters,
                'filterOptions' => $filterOptions,
                'reportUsers' => $reportUsers,
                'schedules' => $schedules,
                'retentionDays' => (int)(require __DIR__ . '/../src/config.php')['reports']['retention_days'],
            ]); break;
        case '/reports/download':
            require_permission('reports.view');
            $id = trim($_GET['id'] ?? '');
            $format = strtolower(trim($_GET['format'] ?? 'pdf'));
            if (!in_array($format, ['pdf', 'md', 'csv'], true)) {
                http_response_code(400);
                exit('Định dạng tải báo cáo không hợp lệ.');
            }
            $job = $id !== '' ? ai_job_find($id) : null;
            if (!$job || $job['job_type'] !== 'report' || !report_job_visible_to_user($job, $actorId) || $job['status'] !== 'succeeded') {
                http_response_code(404);
                exit('Báo cáo chưa hoàn thành hoặc không tìm thấy.');
            }
            $config = require __DIR__ . '/../src/config.php';
            $expiresAt = (new DateTimeImmutable($job['created_at']))->modify('+' . (int)$config['reports']['retention_days'] . ' days');
            if (new DateTimeImmutable('now') >= $expiresAt) {
                http_response_code(410);
                exit('Báo cáo đã hết hạn lưu trữ. Hãy tạo báo cáo mới.');
            }
            $exportDir = $config['reports']['dir'] ?? (dirname(__DIR__, 2) . '/reports/exports');
            $filePath = rtrim($exportDir, '/\\') . '/' . basename($job['id']) . '.' . $format;
            if (!file_exists($filePath)) {
                $localPath = dirname(__DIR__, 2) . '/reports/exports/' . basename($job['id']) . '.' . $format;
                if (file_exists($localPath)) {
                    $filePath = $localPath;
                } else {
                    http_response_code(404);
                    exit('Tệp báo cáo không tồn tại trên máy chủ.');
                }
            }
            if ($format === 'pdf') {
                $handle = fopen($filePath, 'rb');
                $signature = $handle ? fread($handle, 5) : false;
                if ($handle) {
                    fclose($handle);
                }
                if ($signature !== '%PDF-') {
                    http_response_code(500);
                    exit('Tệp báo cáo hiện tại không phải PDF hợp lệ. Hãy tạo lại báo cáo sau khi khởi động worker đã cài Dompdf.');
                }
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="report-' . basename($job['id']) . '.pdf"');
            } elseif ($format === 'csv') {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="report-' . basename($job['id']) . '.csv"');
            } else {
                header('Content-Type: text/markdown; charset=utf-8');
                header('Content-Disposition: attachment; filename="report-' . basename($job['id']) . '.md"');
            }
            header('Content-Length: ' . filesize($filePath));
            readfile($filePath);
            exit;
        default: http_response_code(404); view('errors/index',['title'=>'Không tìm thấy trang','error'=>'404 - Đường dẫn không tồn tại.']);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422); view('errors/index',['title'=>'Không thể thực hiện','error'=>$e->getMessage()]);
} catch (PDOException $e) {
    error_log((string)$e); http_response_code($e->getCode()==='23000' ? 409 : 500);
    $message = $e->getCode()==='23000' ? 'Dữ liệu trùng hoặc đang được sử dụng. Hãy kiểm tra thông tin và thử lại.' : 'Không thể truy cập dữ liệu. Kiểm tra kết nối MySQL và chạy migration 001 trước khi dùng bản mở rộng.';
    // Error rendering must not query permissions again when the database is unavailable.
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Không thể truy cập dữ liệu</title><link rel="stylesheet" href="/assets/css/admin.css"></head><body class="login-page"><main class="login-card"><h1>Không thể xử lý dữ liệu</h1><p role="alert">' . e($message) . '</p><a class="btn secondary" href="/">Quay lại</a></main></body></html>';
} catch (Throwable $e) {
    error_log((string)$e); http_response_code(500); echo 'Có lỗi xử lý. Vui lòng kiểm tra nhật ký PHP.';
}

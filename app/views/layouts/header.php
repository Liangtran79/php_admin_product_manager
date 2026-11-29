<?php
$config = require __DIR__ . '/../../src/config.php';
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
?>
<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><title><?= e($title ?? $config['app']['name']) ?></title><meta name="viewport" content="width=device-width, initial-scale=1.0"><link rel="stylesheet" href="/assets/css/admin.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"></head><body>
<?php if (!empty($_SESSION['admin_id'])): ?>
<div class="admin-layout"><aside class="sidebar">
<div class="brand"><div class="brand-icon"><i class="fa-solid fa-boxes-stacked"></i></div><div><strong>Kho & Sản phẩm</strong><small>PHP · Bài thực hành mở rộng</small></div></div>
<nav class="nav">
<?php foreach ([['/dashboard','dashboard.view','fa-chart-pie','Tổng quan tồn kho'],['/inventory','inventory.view','fa-boxes-stacked','Tồn kho theo vị trí'],['/stock-movements','inventory.view','fa-clock-rotate-left','Sổ biến động kho'],['/documents','documents.view','fa-file-invoice','Phiếu nhập / xuất'],['/products','products.view','fa-box-open','Sản phẩm'],['/categories','categories.view','fa-folder-tree','Danh mục sản phẩm'],['/prices','prices.view','fa-tag','Giá theo thời gian'],['/warehouse-catalog','warehouse.manage','fa-warehouse','Danh mục kho'],['/access','access.manage','fa-shield-halved','Nhóm & phân quyền'],['/ai','ai.ask','fa-robot','Hỏi dữ liệu AI'],['/reports','reports.view','fa-file-lines','Báo cáo & PDF']] as [$href,$permission,$icon,$label]): ?>
<?php if (can($permission)): ?><a class="<?= str_starts_with($currentPath,$href) ? 'active' : '' ?>" href="<?= e($href) ?>"><i class="fa-solid <?= $icon ?>" style="width: 18px; margin-right: 8px;"></i><?= e($label) ?></a><?php endif; ?>
<?php endforeach; ?>
</nav><form class="logout-form" method="POST" action="/logout"><?= csrf_field() ?><button class="btn secondary" type="submit"><i class="fa-solid fa-right-from-bracket" style="margin-right: 6px;"></i>Đăng xuất</button></form>
</aside><main class="main"><header class="topbar"><div><small class="eyebrow">QUẢN TRỊ KHO HÀNG</small><h1><?= e($title ?? 'Admin') ?></h1><p><?= e($_SESSION['admin_full_name'] ?: $_SESSION['admin_username']) ?> · Giờ Việt Nam (UTC+7)</p></div></header>
<?php if (!empty($_SESSION['flash'])): ?><div class="alert success" role="status"><?= e($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>
<?php endif; ?>

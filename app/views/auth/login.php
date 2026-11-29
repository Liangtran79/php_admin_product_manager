<div class="login-page">
    <div class="login-card">
        <h1>Admin Login</h1>
        <p>Đăng nhập để quản lý danh mục và sản phẩm.</p>
        <?php if (!empty($error)): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <form method="POST" action="/login" id="loginForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="form-group"><label>Tài khoản hoặc email</label><input type="text" name="username" id="username" placeholder="Nhập tài khoản hoặc email" autocomplete="username"><small class="field-error" id="usernameError"></small></div>
            <div class="form-group"><label>Mật khẩu</label><input type="password" name="password" id="password" placeholder="Nhập mật khẩu" autocomplete="current-password"><small class="field-error" id="passwordError"></small></div>
            <button class="btn primary full" type="submit">Đăng nhập</button>
        </form>
    </div>
</div>
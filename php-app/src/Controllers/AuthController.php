<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\AppConfig;
use App\Repositories\RepositoryFactory;
use App\Services\RateLimiterService;

final class AuthController
{
    private RateLimiterService $limiter;

    public function __construct(private RepositoryFactory $repos, ?RateLimiterService $limiter = null)
    {
        $this->limiter = $limiter ?? new RateLimiterService();
    }

    public function showLogin(): void
    {
        if (is_admin()) {
            redirect('/admin/images');
        }
        render_view('auth/login', ['pageTitle' => 'Đăng nhập quản trị']);
    }

    public function login(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Phiên làm việc không hợp lệ (CSRF). Vui lòng thử lại.');
            redirect('/login');
        }

        $ip = RateLimiterService::clientIp();
        $rl = $this->limiter->check('login', $ip, AppConfig::rateLimitLoginMax(), AppConfig::rateLimitLoginWindow());
        if (!$rl['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . $rl['retry_after']);
            flash('error', "Bạn đã thử đăng nhập quá nhiều lần. Vui lòng thử lại sau {$rl['retry_after']} giây.");
            redirect('/login');
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            flash('error', 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.');
            redirect('/login');
        }

        $user = $this->repos->users->findByUsername($username);
        if ($user === null || !password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            $this->limiter->hit('login', $ip, AppConfig::rateLimitLoginMax(), AppConfig::rateLimitLoginWindow());
            flash('error', 'Tên đăng nhập hoặc mật khẩu không chính xác.');
            redirect('/login');
        }

        $this->limiter->clear('login', $ip);

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (string) $user['id'],
            'username' => (string) $user['username'],
            'role' => (string) ($user['role'] ?? 'viewer'),
        ];

        flash('success', 'Đăng nhập thành công với quyền ' . e((string) $user['role']) . '.');
        redirect('/admin/images');
    }

    public function logout(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? null)) {
            redirect('/');
        }
        unset($_SESSION['user']);
        session_regenerate_id(true);
        flash('info', 'Bạn đã đăng xuất.');
        redirect('/');
    }
}

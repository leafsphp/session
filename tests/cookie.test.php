<?php

use Leaf\Http\Session;

/**
 * PHP locks session cookie settings in when the session starts, and the config
 * classes these tests need would leak into every other test file. So each case
 * runs in its own PHP process and reports the cookie params the session got.
 */
function sessionCookieWith(string $setup): array
{
    $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);

    $script = <<<PHP
    <?php
    $setup
    namespace {
        require $autoload;
        \\Leaf\\Http\\Session::set('started', true);
        echo json_encode(session_get_cookie_params());
    }
    PHP;

    // a script file, not `php -r`: quoting a multi-line script breaks on Windows
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('leaf-session-', true) . '.php';
    file_put_contents($file, $script);

    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');

    unlink($file);

    return json_decode((string) $output, true) ?? ['error' => $output];
}

const AUTH_CONFIG_STUB = <<<'PHP'
namespace Leaf\Auth {
    class Config {
        public static array $config = [];
        public static function get($key = null) { return static::$config[$key] ?? null; }
    }
}
PHP;

const LEAF_CONFIG_STUB = <<<'PHP'
namespace Leaf {
    class Config {
        public static array $config = [];
        public static function getStatic($key) { return static::$config[$key] ?? null; }
    }
}
PHP;

test('a session started without any config keeps PHP defaults', function () {
    $params = sessionCookieWith('');

    expect($params['secure'])->toBe((bool) ini_get('session.cookie_secure'));
    expect($params['samesite'])->toBe((string) ini_get('session.cookie_samesite'));
});

test('a session started through session() uses the auth cookie config when session auth is on', function () {
    $params = sessionCookieWith(AUTH_CONFIG_STUB . <<<'PHP'

    namespace {
        \Leaf\Auth\Config::$config = [
            'session' => true,
            'session.cookie' => ['secure' => true, 'httponly' => true, 'samesite' => 'strict'],
        ];
    }
    PHP);

    expect($params['secure'])->toBeTrue();
    expect($params['httponly'])->toBeTrue();
    expect(strtolower($params['samesite']))->toBe('strict');
});

test('the auth cookie config is left alone when session auth is off', function () {
    $params = sessionCookieWith(AUTH_CONFIG_STUB . <<<'PHP'

    namespace {
        \Leaf\Auth\Config::$config = [
            'session' => false,
            'session.cookie' => ['secure' => true, 'httponly' => true, 'samesite' => 'strict'],
        ];
    }
    PHP);

    expect($params['secure'])->toBe((bool) ini_get('session.cookie_secure'));
});

test('without session auth, the session uses Leaf\'s own session.cookie config', function () {
    $params = sessionCookieWith(LEAF_CONFIG_STUB . <<<'PHP'

    namespace {
        \Leaf\Config::$config = [
            'session.cookie' => ['secure' => null, 'httponly' => true, 'samesite' => 'lax'],
        ];
    }
    PHP);

    expect($params['httponly'])->toBeTrue();
    expect(strtolower($params['samesite']))->toBe('lax');
    // a null value means "not decided", so PHP's own setting stays
    expect($params['secure'])->toBe((bool) ini_get('session.cookie_secure'));
});

test('unknown keys in the cookie config are ignored', function () {
    $params = sessionCookieWith(LEAF_CONFIG_STUB . <<<'PHP'

    namespace {
        \Leaf\Config::$config = [
            'session.cookie' => ['httponly' => true, 'nonsense' => 'value'],
        ];
    }
    PHP);

    expect($params)->not->toHaveKey('error');
    expect($params['httponly'])->toBeTrue();
});

test('isActive reports the session state without starting one', function () {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    expect(Session::isActive())->toBeFalse();
    expect(session_status())->not->toBe(PHP_SESSION_ACTIVE);

    Session::start();

    expect(Session::isActive())->toBeTrue();
});

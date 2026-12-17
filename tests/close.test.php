<?php

use Leaf\Http\Session;

// PHP locks a session until the request ends. close() saves it and lets the
// lock go early, and reads keep working from what was already loaded.

test('close() saves the session and ends it', function () {
    Session::set('name', 'JMitchell');
    Session::close();

    expect(session_status())->not()->toBe(PHP_SESSION_ACTIVE);
    expect(Session::isClosed())->toBeTrue();
});

test('reads after close() do not open the session again', function () {
    Session::set('user.name', 'JMitchell');
    Session::close();

    expect(Session::get('user.name'))->toBe('JMitchell');
    expect(Session::has('user.name'))->toBeTrue();
    expect(Session::body())->toHaveKey('user');
    expect(Session::id())->not()->toBe('');
    expect(session_status())->not()->toBe(PHP_SESSION_ACTIVE);
});

test('a write after close() opens the session again and is kept', function () {
    Session::set('count', 1);
    Session::close();

    Session::set('count', 2);

    expect(session_status())->toBe(PHP_SESSION_ACTIVE);
    expect(Session::isClosed())->toBeFalse();

    Session::close();

    expect(Session::get('count'))->toBe(2);
});

test('what was written before close() is there when the session is opened again', function () {
    Session::set('kept', 'yes');
    Session::close();

    $_SESSION = [];
    Session::start();

    expect($_SESSION['kept'])->toBe('yes');
});

test('close() with no session open does nothing', function () {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    Session::close();

    expect(session_status())->not()->toBe(PHP_SESSION_ACTIVE);
});

test('a session that was never closed is not reported as closed', function () {
    Session::start();

    expect(Session::isClosed())->toBeFalse();
});

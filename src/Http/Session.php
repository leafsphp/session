<?php

namespace Leaf\Http;

use Leaf\Anchor;

/**
 * Leaf Session
 * ----------------
 * App session management made simple with Leaf
 *
 * @author Michael Darko
 * @since 1.5.0
 */
class Session
{
    /**
     * Id of the session this request closed with close(), if it did
     */
    protected static $closed = null;

    /**
     * Start a session if one isn't already started
     */
    public static function start()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $cookie = static::cookieParams();

            if ($cookie) {
                session_set_cookie_params($cookie);
            }

            session_start();
        }
    }

    /**
     * Save the session and let go of its lock, for a request that is done writing to it.
     *
     * PHP holds a lock on the session until the request ends, so a second request
     * from the same visitor waits for the first. After close() that wait is over.
     * Reads keep working from what was loaded, and a later write opens the
     * session again.
     */
    public static function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            static::$closed = session_id();

            session_write_close();
        }
    }

    /**
     * Has this request closed the session it was using?
     */
    public static function isClosed(): bool
    {
        return static::$closed !== null
            && static::$closed !== ''
            && session_status() !== PHP_SESSION_ACTIVE
            && session_id() === static::$closed;
    }

    /**
     * Make the session readable: start it, unless this request has closed it,
     * in which case what was loaded is still in $_SESSION
     */
    protected static function open(): void
    {
        if (!static::isClosed()) {
            static::start();
        }
    }

    /**
     * Check if a session is active without starting one
     */
    public static function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * The cookie settings a new session should start with.
     *
     * PHP locks these in when the session starts, so whichever code touches the
     * session first has to apply them. Leaf Auth's `session.cookie` is used when
     * session auth is on, then Leaf's own `session.cookie` config.
     *
     * @return array<string, mixed>
     */
    protected static function cookieParams(): array
    {
        $cookie = null;

        if (class_exists('Leaf\Auth\Config') && \Leaf\Auth\Config::get('session')) {
            $cookie = \Leaf\Auth\Config::get('session.cookie');
        }

        if (!is_array($cookie) && class_exists('Leaf\Config')) {
            $cookie = \Leaf\Config::getStatic('session.cookie');
        }

        if (!is_array($cookie)) {
            return [];
        }

        $allowed = ['lifetime', 'path', 'domain', 'secure', 'httponly', 'samesite'];

        return array_filter(
            array_intersect_key($cookie, array_flip($allowed)),
            fn ($value) => $value !== null,
        );
    }

    /**
     * Get a session variable
     *
     * @param string|array $param The session variable to get
     * @param mixed $default The default value to return if the requested value cannot be found
     * @param bool $sanitize Sanitize the data before returning it?
     *
     * @return mixed
     */
    public static function get($param, $default = null, bool $sanitize = true)
    {
        static::open();

        $data = Anchor::deepGetDot($_SESSION, $param);

        if ($sanitize) {
            $data = Anchor::sanitize($data);
        }

        return $data ?? $default;
    }

    /**
     * Returns the requested value and removes it from the session
     *
     * This is identical to calling `get` first and then `unset` for the same key
     *
     * @param string $key the key to retrieve and remove the value for
     * @param mixed $defaultValue the default value to return if the requested value cannot be found
     * @param bool $sanitize Whether to sanitize the returned value
     *
     * @return mixed the requested value or the default value
     */
    public static function retrieve($key, $default = null, $sanitize = true)
    {
        static::start();

        $value = static::get($key, $default, $sanitize);
        static::unsetSessionVar($key);

        return $value;
    }

    /**
     * Get all session variables as an array
     *
     * @return array array of session variables
     */
    public static function body()
    {
        static::open();

        return $_SESSION;
    }

    /**
     * Get all session variables as an array
     */
    public static function all(): array
    {
        return static::body();
    }

    /**
     * Set a new session variable
     *
     * @param mixed $key: The session variable key
     * @param mixed $value: The session variable value
     *
     * @return void
     */
    public static function set($key, $value = null)
    {
        static::start();
        $_SESSION = Anchor::deepSetDot($_SESSION, $key, $value);
    }

    /**
     * Append to data in session
     *
     * @param mixed $key The session variable key
     * @param mixed $value The session variable value
     *
     * @return void
     */
    public static function append($key, $value = null)
    {
        static::start();

        $data = static::get($key, null, false);

        if (!$data) {
            $data = $value;
        } elseif (\is_array($data)) {
            $data[] = $value;
        } else {
            $data .= $value;
        }

        $_SESSION = Anchor::deepSetDot($_SESSION, $key, $data);
    }

    /**
     * Remove a session variable
     */
    protected static function unsetSessionVar($key)
    {
        static::start();
        $_SESSION = Anchor::deepUnsetDot($_SESSION, $key);
    }

    /**
     * Remove a session variable
     *
     * @param string $key: The session variable key
     */
    public static function unset($key)
    {
        static::start();

        if (is_array($key)) {
            foreach ($key as $field) {
                static::unsetSessionVar($field);
            }
        } else {
            static::unsetSessionVar($key);
        }
    }

    /**
     * Alias for unset
     */
    public static function delete($key)
    {
        static::unset($key);
    }

    /**
     * Remove a session variable
     */
    public static function remove($key)
    {
        static::unset($key);
    }

    /**
     * Remove all session variables
     */
    public static function clear()
    {
        static::start();

        return session_unset();
    }

    /**
     * End the current session
     */
    public static function destroy()
    {
        static::start();
        session_destroy();
    }

    /**
     * Reset the current session
     *
     * @param string $id id to overwrite the default
     */
    public static function reset($id = null)
    {
        static::start();
        session_reset();
        static::id($id);
    }

    /**
     * Get the current session id: will set the session id if none is found
     *
     * @param string $id id to override the default
     *
     * @return string
     */
    public static function id($id = null)
    {
        if (!$id) {
            static::open();

            return session_id();
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        session_id($id);
        static::start();

        return $id;
    }

    /**
     * Regenerate the session id/Generate a new session if none exists
     *
     * @param bool $clearData Clear all session data?
     *
     * @return bool True on success, false on failure
     */
    public static function regenerate($clearData = false)
    {
        static::start();

        return session_regenerate_id($clearData);
    }

    /**
     * Encodes the current session data as a string
     *
     * @return string
     */
    public static function encode(): string
    {
        static::start();

        return session_encode();
    }

    /**
     * Decodes session data from a string
     *
     * @return bool
     */
    public static function decode($data)
    {
        static::start();

        return session_decode($data);
    }

    // -------------- flash messages ---------------
    /**
     * Set or get a flash message
     *
     * @param string|null $message The flash message
     */
    public static function flash($message = null)
    {
        if (!$message) {
            return \Leaf\Flash::display();
        }

        \Leaf\Flash::set($message);
    }

    /**
     * Has Session Item
     *
     * @return bool
     */
    public static function has($key)
    {
        return static::get($key) !== null;
    }
}

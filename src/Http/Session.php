<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         0.10.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http;

use Cake\Core\App;
use Cake\Core\Exception\CakeException;
use Cake\Error\Debugger;
use Cake\Utility\Hash;
use Closure;
use InvalidArgumentException;
use SessionHandlerInterface;

use function Cake\Core\env;

use const PHP_SESSION_ACTIVE;

/**
 * This class is a wrapper for the native PHP session functions. It provides
 * several presets for the most common session configuration
 * via external handlers and helps with using sessions in CLI without any warnings.
 *
 * Sessions can be created from the defaults using `Session::create()` or you can get
 * an instance of a new session by just instantiating this class and passing the complete
 * options you want to use.
 *
 * When specific options are omitted, this class will take its defaults from the configuration
 * values from the `session.*` directives in php.ini. This class will also alter such
 * directives when configuration values are provided.
 *
 * @phpstan-consistent-constructor
 */
class Session
{
    use ClockTrait;

    /**
     * The Session handler instance used as an engine for persisting the session data.
     */
    protected ?SessionHandlerInterface $engine = null;

    /**
     * Indicates whether the sessions has already started
     */
    protected bool $started = false;

    /**
     * The time in seconds the session will be valid for
     */
    protected int $lifetime = 0;

    /**
     * Whether this session is running under a CLI environment
     */
    protected bool $isCLI = false;

    /**
     * Info about where the headers were sent.
     *
     * @var array{filename: string, line: int}|null
     */
    protected ?array $headerSentInfo = null;

    /**
     * Returns a new instance of a session after building a configuration bundle for it.
     * This function allows an options array which will be used for configuring the session
     * and the handler to be used. The most important key in the configuration array is
     * `defaults`, which indicates the set of configurations to inherit from, the possible
     * defaults are:
     *
     * - php: just use session as configured in php.ini
     * - cache: Use the CakePHP caching system as an storage for the session, you will need
     *   to pass the `config` key with the name of an already configured Cache engine.
     * - database: Use the CakePHP ORM to persist and manage sessions. By default this requires
     *   a table in your database named `sessions` or a `model` key in the configuration
     *   to indicate which Table object to use.
     * - cake: Use files for storing the sessions, but let CakePHP manage them and decide
     *   where to store them.
     *
     * The full list of options follows:
     *
     * - defaults: either 'php', 'database', 'cache' or 'cake' as explained above.
     * - handler: An array containing the handler configuration
     * - ini: A list of php.ini directives to set before the session starts.
     * - timeout: The 'idle timeout' in minutes. If not request is received for `timeout`
     *   minutes the session will be regenerated.
     *
     * @see \Cake\Http\Session::__construct()
     */
    public static function create(array $sessionConfig = []): static
    {
        if (isset($sessionConfig['defaults'])) {
            $sessionConfig = Hash::merge(static::defaultConfig($sessionConfig['defaults']), $sessionConfig);
        }

        if (
            !isset($sessionConfig['ini']['session.cookie_secure'])
            && env('HTTPS')
            && ini_get('session.cookie_secure') != 1
        ) {
            $sessionConfig['ini']['session.cookie_secure'] = 1;
        }

        if (
            !isset($sessionConfig['ini']['session.name'])
            && isset($sessionConfig['cookie'])
        ) {
            $sessionConfig['ini']['session.name'] = $sessionConfig['cookie'];
        }

        if (!isset($sessionConfig['ini']['session.use_strict_mode']) && ini_get('session.use_strict_mode') != 1) {
            $sessionConfig['ini']['session.use_strict_mode'] = 1;
        }

        if (!isset($sessionConfig['ini']['session.cookie_httponly']) && ini_get('session.cookie_httponly') != 1) {
            $sessionConfig['ini']['session.cookie_httponly'] = 1;
        }

        return new static($sessionConfig);
    }

    /**
     * Get one of the pre-baked default session configurations.
     *
     * @param string $name Config name.
     * @throws \Cake\Core\Exception\CakeException When an invalid name is used.
     */
    protected static function defaultConfig(string $name): array
    {
        $defaults = [
            'php' => [
                'ini' => [
                    'session.use_trans_sid' => 0,
                ],
            ],
            'cake' => [
                'ini' => [
                    'session.use_trans_sid' => 0,
                    'session.serialize_handler' => 'php',
                    'session.use_cookies' => 1,
                    'session.save_path' => (defined('TMP') ? TMP : sys_get_temp_dir() . DIRECTORY_SEPARATOR)
                         . 'sessions',
                    'session.save_handler' => 'files',
                ],
            ],
            'cache' => [
                'ini' => [
                    'session.use_trans_sid' => 0,
                    'session.use_cookies' => 1,
                ],
                'handler' => [
                    'engine' => 'CacheSession',
                    'config' => 'default',
                ],
            ],
            'database' => [
                'ini' => [
                    'session.use_trans_sid' => 0,
                    'session.use_cookies' => 1,
                    'session.serialize_handler' => 'php',
                ],
                'handler' => [
                    'engine' => 'DatabaseSession',
                ],
            ],
        ];

        if (!isset($defaults[$name])) {
            throw new CakeException(sprintf(
                'Invalid session defaults name `%s`. Valid values are: %s.',
                $name,
                implode(', ', array_keys($defaults)),
            ));
        }

        if (empty(ini_get('session.cookie_samesite'))) {
            $defaults[$name]['ini']['session.cookie_samesite'] = 'Lax';
        }

        return $defaults[$name];
    }

    /**
     * ### Configuration:
     *
     * - timeout: The time in minutes that a session can be idle and remain valid.
     *  If set to 0, no server side timeout will be applied.
     * - cookiePath: The url path for which session cookie is set. Maps to the
     *   `session.cookie_path` php.ini config. Defaults to base path of app.
     * - ini: A list of php.ini directives to change before the session start.
     * - handler: An array containing at least the `engine` key. To be used as the session
     *   engine for persisting data. The rest of the keys in the array will be passed as
     *   the configuration array for the engine. You can set the `engine` key to an already
     *   instantiated session handler object.
     *
     * @param array<string, mixed> $config The Configuration to apply to this session object
     */
    public function __construct(array $config = [])
    {
        $config += [
            'timeout' => null,
            'cookie' => null,
            'ini' => [],
            'handler' => [],
        ];

        $lifetime = (int)ini_get('session.gc_maxlifetime');
        if ($config['timeout'] !== null) {
            $lifetime = (int)$config['timeout'] * 60;
        }
        $this->configureSessionLifetime($lifetime);

        if ($config['cookie']) {
            $config['ini']['session.name'] = $config['cookie'];
        }

        if (!isset($config['ini']['session.cookie_path'])) {
            $cookiePath = empty($config['cookiePath']) ? '/' : $config['cookiePath'];
            $config['ini']['session.cookie_path'] = $cookiePath;
        }

        $this->options($config['ini']);

        if (!empty($config['handler'])) {
            $class = $config['handler']['engine'];
            unset($config['handler']['engine']);
            $this->engine($class, $config['handler']);
        }

        $this->isCLI = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
        session_register_shutdown();
    }

    /**
     * Sets the session handler instance to use for this session.
     * If a string is passed for the first argument, it will be treated as the
     * class name and the second argument will be passed as the first argument
     * in the constructor.
     *
     * If an instance of a SessionHandlerInterface is provided as the first argument,
     * the handler will be set to it.
     *
     * If no arguments are passed it will return the currently configured handler instance
     * or null if none exists.
     *
     * @param \SessionHandlerInterface|string|null $class The session handler to use
     * @param array<string, mixed> $options the options to pass to the SessionHandler constructor
     * @throws \InvalidArgumentException
     */
    public function engine(
        SessionHandlerInterface|string|null $class = null,
        array $options = [],
    ): ?SessionHandlerInterface {
        if ($class === null) {
            return $this->engine;
        }
        if ($class instanceof SessionHandlerInterface) {
            return $this->setEngine($class);
        }

        /** @var class-string<\SessionHandlerInterface>|null $className */
        $className = App::className($class, 'Http/Session');
        if ($className === null) {
            throw new InvalidArgumentException(
                sprintf('The class `%s` does not exist and cannot be used as a session engine', $class),
            );
        }

        return $this->setEngine(new $className($options));
    }

    /**
     * Set the engine property and update the session handler in PHP.
     *
     * @param \SessionHandlerInterface $handler The handler to set
     */
    protected function setEngine(SessionHandlerInterface $handler): SessionHandlerInterface
    {
        if (!headers_sent() && session_status() !== PHP_SESSION_ACTIVE) {
            session_set_save_handler($handler, false);
        }

        return $this->engine = $handler;
    }

    /**
     * Calls ini_set for each of the keys in `$options` and set them
     * to the respective value in the passed array.
     *
     * ### Example:
     *
     * ```
     * $session->options(['session.use_cookies' => 1]);
     * ```
     *
     * @param array<string, mixed> $options Ini options to set.
     * @throws \Cake\Core\Exception\CakeException if any directive could not be set
     */
    public function options(array $options): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        foreach ($options as $setting => $value) {
            if (ini_set($setting, (string)$value) === false) {
                throw new CakeException(
                    sprintf('Unable to configure the session, setting %s failed.', $setting),
                );
            }
        }
    }

    /**
     * Return a callback that detaches this process from the current session.
     *
     * PHP keeps the session ID after a session is closed. Without this cleanup, the next request handled
     * by the same process could continue the previous visitor's session.
     *
     * @return \Closure(): void
     */
    public static function requestResetter(): Closure
    {
        return static function (): void {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
            } finally {
                // Detach even when the save handler throws.
                unset($_SESSION);

                // PHP rejects a new ID once headers are sent. Runtimes that send native headers reload the
                // session extension between requests, which clears the ID as well.
                if (session_id() !== '' && (!ini_get('session.use_cookies') || !headers_sent())) {
                    session_id('');
                }
            }
        };
    }

    /**
     * Starts the Session.
     *
     * @return bool True if session was started
     * @throws \Cake\Core\Exception\CakeException if the session was already started
     */
    public function start(): bool
    {
        if ($this->started) {
            return true;
        }

        if ($this->isCLI) {
            $_SESSION = [];
            $this->id('cli');

            return $this->started = true;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            throw new CakeException('Session was already started');
        }
        $filename = null;
        $line = null;
        if (ini_get('session.use_cookies') && headers_sent($filename, $line)) {
            $this->headerSentInfo = ['filename' => $filename, 'line' => $line];

            return false;
        }

        if (!session_start()) {
            throw new CakeException('Could not start the session');
        }

        $this->started = true;

        if ($this->timedOut()) {
            $this->destroy();

            return $this->start();
        }

        return $this->started;
    }

    /**
     * Write data and close the session
     */
    public function close(): void
    {
        if (!$this->started) {
            return;
        }

        if ($this->isCLI) {
            $this->started = false;

            return;
        }

        if (!session_write_close()) {
            throw new CakeException('Could not close the session');
        }

        $this->started = false;
    }

    /**
     * Determine if Session has already been started.
     *
     * @return bool True if session has been started.
     */
    public function started(): bool
    {
        return $this->started || session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Returns true if given variable name is set in session.
     *
     * @param string|null $name Variable name to check for
     * @return bool True if variable is there
     */
    public function check(?string $name = null): bool
    {
        if ($this->hasSession() && !$this->started()) {
            $this->start();
        }

        if (!isset($_SESSION)) {
            return false;
        }

        if ($name === null) {
            return (bool)$_SESSION;
        }

        return Hash::get($_SESSION, $name) !== null;
    }

    /**
     * Returns given session variable, or all of them, if no parameters given.
     *
     * @param string|null $name The name of the session variable (or a path as sent to Hash.extract)
     * @param mixed $default The return value when the path does not exist
     * @return mixed|null The value of the session variable, or default value if a session
     *   is not available, can't be started, or provided $name is not found in the session.
     */
    public function read(?string $name = null, mixed $default = null): mixed
    {
        if ($this->hasSession() && !$this->started()) {
            $this->start();
        }

        if (!isset($_SESSION)) {
            return $default;
        }

        if ($name === null) {
            return $_SESSION ?: [];
        }

        return Hash::get($_SESSION, $name, $default);
    }

    /**
     * Returns given session variable, or throws Exception if not found.
     *
     * @param string $name The name of the session variable (or a path as sent to Hash.extract)
     * @throws \Cake\Core\Exception\CakeException
     */
    public function readOrFail(string $name): mixed
    {
        if (!$this->check($name)) {
            throw new CakeException(sprintf('Expected session key `%s` not found.', $name));
        }

        return $this->read($name);
    }

    /**
     * Reads and deletes a variable from session.
     *
     * @param string $name The key to read and remove (or a path as sent to Hash.extract).
     * @return mixed|null The value of the session variable, null if session not available,
     *   session not started, or provided name not found in the session.
     */
    public function consume(string $name): mixed
    {
        if (!$name) {
            return null;
        }
        $value = $this->read($name);
        if ($value !== null) {
            $this->overwrite($_SESSION, Hash::remove($_SESSION, $name));
        }

        return $value;
    }

    /**
     * Writes value to given session variable name.
     *
     * @param array|string $name Name of variable
     * @param mixed $value Value to write
     */
    public function write(array|string $name, mixed $value = null): void
    {
        $started = $this->started() || $this->start();
        if (!$started) {
            $message = 'Could not start the session';
            if ($this->headerSentInfo !== null) {
                $message .= sprintf(
                    ', headers already sent in file `%s` on line `%s`',
                    Debugger::trimPath($this->headerSentInfo['filename']),
                    $this->headerSentInfo['line'],
                );
            }

            throw new CakeException($message);
        }

        if (!is_array($name)) {
            $name = [$name => $value];
        }

        $data = $_SESSION ?? [];
        foreach ($name as $key => $val) {
            $data = Hash::insert($data, $key, $val);
        }

        $this->overwrite($_SESSION, $data);
    }

    /**
     * Returns the session ID.
     * Calling this method will not auto start the session. You might have to manually
     * assert a started session.
     *
     * Passing an ID into it, you can also replace the session ID if the session
     * has not already been started.
     * Note that depending on the session handler, not all characters are allowed
     * within the session ID. For example, the file session handler only allows
     * characters in the range a-z A-Z 0-9 , (comma) and - (minus).
     *
     * @param string|null $id ID to replace the current session ID.
     * @return string Session ID
     */
    public function id(?string $id = null): string
    {
        if ($id !== null && !headers_sent()) {
            session_id($id);
        }

        return (string)session_id();
    }

    /**
     * Removes a variable from session.
     *
     * @param string $name Session variable to remove
     */
    public function delete(string $name): void
    {
        if ($this->check($name)) {
            $this->overwrite($_SESSION, Hash::remove($_SESSION, $name));
        }
    }

    /**
     * Used to write new data to _SESSION, since PHP doesn't like us setting the _SESSION var itself.
     *
     * @param array $old Set of old variables => values
     * @param array $new New set of variable => value
     */
    protected function overwrite(array &$old, array $new): void
    {
        foreach ($old as $key => $var) {
            if (!isset($new[$key])) {
                unset($old[$key]);
            }
        }

        foreach ($new as $key => $var) {
            $old[$key] = $var;
        }
    }

    /**
     * Helper method to destroy invalid sessions.
     */
    public function destroy(): void
    {
        if ($this->hasSession() && !$this->started()) {
            $this->start();
        }

        if (!$this->isCLI && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        $_SESSION = [];
        $this->started = false;
    }

    /**
     * Clears the session.
     *
     * Optionally it also clears the session id and renews the session.
     *
     * @param bool $renew If session should be renewed, as well. Defaults to false.
     */
    public function clear(bool $renew = false): void
    {
        $_SESSION = [];
        if ($renew) {
            $this->renew();
        }
    }

    /**
     * Returns whether a session exists
     */
    protected function hasSession(): bool
    {
        $sessionName = session_name();

        return !ini_get('session.use_cookies')
            || ($sessionName !== false && isset($_COOKIE[$sessionName]))
            || $this->isCLI
            || (ini_get('session.use_trans_sid') && $sessionName !== false && isset($_GET[$sessionName]));
    }

    /**
     * Restarts this session.
     */
    public function renew(): void
    {
        if (!$this->hasSession() || $this->isCLI) {
            return;
        }

        $this->start();
        $params = session_get_cookie_params();
        unset($params['lifetime']);
        $params['expires'] = time() - 42_000;
        setcookie(
            (string)session_name(),
            '',
            $params,
        );

        if (session_id() !== '') {
            session_regenerate_id(true);
        }
    }

    /**
     * Returns true if the session is no longer valid because the last time it was
     * accessed was after the configured timeout.
     */
    protected function timedOut(): bool
    {
        $time = $this->read('Config.time');
        $result = false;

        $checkTime = $time !== null && $this->lifetime > 0;
        $now = (int)$this->currentTime();
        if ($checkTime && ($now - (int)$time > $this->lifetime)) {
            $result = true;
        }

        $this->write('Config.time', $now);

        return $result;
    }

    /**
     * Set the session timeout period.
     *
     * If set to `0`, no server side timeout will be applied.
     *
     * @param int $lifetime in seconds
     * @throws \Cake\Core\Exception\CakeException
     */
    public function setSessionLifetime(int $lifetime): void
    {
        if ($this->started()) {
            throw new CakeException("Can't modify session lifetime after session has already been started.");
        }

        $this->configureSessionLifetime($lifetime);
    }

    protected function configureSessionLifetime(int $lifetime): void
    {
        if ($lifetime !== 0) {
            $this->options([
                'session.gc_maxlifetime' => $lifetime,
            ]);
        }

        $this->lifetime = $lifetime;
    }
}

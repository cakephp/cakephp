<?php
declare(strict_types=1);

/**
 * CakePHP(tm) :  Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakefoundation.org CakePHP(tm) Project
 * @since         1.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Log\Engine;

use Cake\Log\Formatter\DefaultFormatter;
use Cake\Utility\Text;
use Stringable;

use function Cake\Core\triggerWarning;

/**
 * File Storage stream for Logging. Writes logs to different files
 * based on the level of log it is.
 */
class FileLog extends BaseLog
{
    /**
     * Default config for this class
     *
     * - `levels` string or array, levels the engine is interested in
     * - `scopes` string or array, scopes the engine is interested in
     * - `file` Log file name
     * - `path` The path to save logs on.
     * - `size` Used to implement basic log file rotation. If log file size
     *   reaches specified size the existing file is renamed by appending timestamp
     *   to filename and new log file is created. Can be integer bytes value or
     *   human-readable string values like '10MB', '100KB' etc.
     * - `rotate` Log files are rotated specified times before being removed.
     *   If value is 0, old versions are removed rather than rotated.
     * - `mask` A mask is applied when log files are created. Left empty no chmod
     *   is made.
     * - `dirMask` The mask used for created folders.
     *
     * @var array<string, mixed>
     */
    protected array $defaultConfig = [
        'path' => null,
        'file' => null,
        'types' => null,
        'levels' => [],
        'scopes' => [],
        'rotate' => 10,
        'size' => 10_485_760, // 10MB
        'mask' => null,
        'dirMask' => 0o777,
        'formatter' => [
            'className' => DefaultFormatter::class,
        ],
    ];

    /**
     * Path to save log files on.
     *
     * @var string
     */
    protected string $path;

    /**
     * The name of the file to save logs into.
     *
     * @var string|null
     */
    protected ?string $file = null;

    /**
     * Max file size, used for log file rotation.
     *
     * @var int|null
     */
    protected ?int $size = null;

    /**
     * Sets protected properties based on config provided
     *
     * @param array<string, mixed> $config Configuration array
     */
    public function __construct(array $config = [])
    {
        parent::__construct($config);

        $this->path = $this->getConfig('path', sys_get_temp_dir() . DIRECTORY_SEPARATOR);
        if (!is_dir($this->path)) {
            mkdir($this->path, $this->config['dirMask'] ^ umask(), true);
        }

        if (!empty($this->config['file'])) {
            $this->file = $this->config['file'];
            if (!str_ends_with($this->file, '.log')) {
                $this->file .= '.log';
            }
        }

        if (!empty($this->config['size'])) {
            if (is_numeric($this->config['size'])) {
                $this->size = (int)$this->config['size'];
            } else {
                $this->size = Text::parseFileSize($this->config['size']);
            }
        }
    }

    /**
     * Implements writing to log files.
     *
     * @param mixed $level The severity level of the message being written.
     * @param \Stringable|string $message The message you want to log.
     * @param array $context Additional information about the logged message
     * @return void
     * @see \Cake\Log\Log::$levels
     * @phpcsSuppress SlevomatCodingStandard.TypeHints.ParameterTypeHint.MissingNativeTypeHint
     */
    public function log($level, Stringable|string $message, array $context = []): void
    {
        $message = $this->interpolate($message, $context);
        $message = $this->formatter->format($level, $message, $context);

        $filename = $this->getFilename($level);
        if ($this->size) {
            $this->rotateFile($filename);
        }

        $pathname = $this->path . $filename;
        $mask = $this->config['mask'];
        if (!$mask) {
            file_put_contents($pathname, $message . "\n", FILE_APPEND);

            return;
        }

        $exists = is_file($pathname);
        file_put_contents($pathname, $message . "\n", FILE_APPEND);
        static $selfError = false;

        if (!$selfError && !$exists && !chmod($pathname, (int)$mask)) {
            $selfError = true;
            triggerWarning(vsprintf(
                'Could not apply permission mask `%s` on log file `%s`',
                [$mask, $pathname],
            ));
            $selfError = false;
        }
    }

    /**
     * Get filename
     *
     * @param string $level The level of log.
     * @return string File name
     */
    protected function getFilename(string $level): string
    {
        $debugTypes = ['notice', 'info', 'debug'];

        if ($this->file) {
            $filename = $this->file;
        } elseif ($level === 'error' || $level === 'warning') {
            $filename = 'error.log';
        } elseif (in_array($level, $debugTypes, true)) {
            $filename = 'debug.log';
        } else {
            $filename = $level . '.log';
        }

        return $filename;
    }

    /**
     * Rotate log file if size specified in config is reached.
     * Also if `rotate` count is reached oldest file is removed.
     *
     * @param string $filename Log file name
     * @return bool|null True if rotated successfully or false in case of error.
     *   Null if file doesn't need to be rotated.
     */
    protected function rotateFile(string $filename): ?bool
    {
        $filePath = $this->path . $filename;
        clearstatcache(true, $filePath);

        if (
            !is_file($filePath)
            || filesize($filePath) < $this->size
        ) {
            return null;
        }

        $rotate = $this->config['rotate'];
        if ($rotate === 0) {
            $result = unlink($filePath);
        } else {
            $result = rename($filePath, $filePath . '.' . time());
        }

        $files = glob($filePath . '.*');
        if ($files) {
            $filesToDelete = count($files) - $rotate;
            while ($filesToDelete > 0) {
                unlink((string)array_shift($files));
                $filesToDelete--;
            }
        }

        return $result;
    }
}

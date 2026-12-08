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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\Exception;

use Cake\Validation\Validator;
use Throwable;

/**
 * Represents an HTTP 422 error caused by failed request data validation.
 *
 * Thrown by `ServerRequest::validate()`. The validation errors are available
 * via `getErrors()` and are included in serialized (e.g. JSON) error responses
 * under the `errors` key.
 *
 * @see \Cake\Http\ServerRequest::validate()
 */
class ValidationException extends UnprocessableContentException
{
    /**
     * Constructor
     *
     * @param array<string, mixed> $errors The validation errors as returned by `Validator::validate()`.
     * @param \Cake\Validation\Validator|null $validator The validator that produced the errors.
     * @param string|null $message If no message is given 'Validation failed' will be the message.
     * @param int|null $code Status code, defaults to 422
     * @param \Throwable|null $previous The previous exception.
     */
    public function __construct(
        protected array $errors,
        protected ?Validator $validator = null,
        ?string $message = null,
        ?int $code = null,
        ?Throwable $previous = null,
    ) {
        if (!$message) {
            $message = 'Validation failed';
        }
        parent::__construct($message, $code, $previous);
    }

    /**
     * Get the validation errors.
     *
     * Outer keys are field names, inner keys are validation rule names and
     * values are the error messages.
     *
     * @return array<string, mixed>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get the validator that produced the errors, if available.
     */
    public function getValidator(): ?Validator
    {
        return $this->validator;
    }
}

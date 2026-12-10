<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Controller;

/**
 * Controller fixture whose first constructor parameter has no type,
 * to verify the factory still passes the active request to it.
 */
class UntypedRequestController extends Controller
{
    /**
     * @param \Cake\Http\ServerRequest $request The active request.
     */
    public function __construct($request) // phpcs:ignore
    {
        parent::__construct($request);
    }
}

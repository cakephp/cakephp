<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Controller;
use Cake\Http\Response;

/**
 * UnionDependenciesController class
 *
 * Separate from Dependencies Controller because unions are not supported in PHP 7.4
 */
class UnionDependenciesController extends Controller
{
    public function typedUnion(string|int $one): Response
    {
        return $this->response->withStringBody(json_encode(compact('one')));
    }
}

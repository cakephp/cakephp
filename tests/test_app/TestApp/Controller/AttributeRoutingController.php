<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Routing\Attribute\Extensions;
use Cake\Routing\Attribute\Get;
use Cake\Routing\Attribute\Middleware;
use Cake\Routing\Attribute\Post;
use Cake\Routing\Attribute\Route;
use Cake\Routing\Attribute\Scope;

/**
 * Controller fixture that defines method-level attribute routes.
 */
#[Scope(path: '/attr', namePrefix: 'attr:')]
#[Extensions(['json'])]
#[Middleware('csrf')]
class AttributeRoutingController extends AttributeRoutingBaseController
{
    /**
     * Action fixture for a bare GET attribute at the inherited scope root.
     */
    #[Get]
    public function root(): void
    {
    }

    /**
     * Action fixture used to verify GET and POST attribute shortcuts.
     */
    #[Get(path: '/index', name: 'index')]
    #[Post(path: '/index', name: 'index-post')]
    public function index(): void
    {
    }

    /**
     * Action fixture used to verify repeated route and middleware attributes.
     */
    #[Get(path: '/repeated', name: 'repeated')]
    #[Get(path: '/repeated-alias', name: 'repeated-alias')]
    #[Middleware('first')]
    #[Middleware('second')]
    public function repeated(): void
    {
    }

    /**
     * Action fixture used to verify placeholder patterns and pass parameters.
     *
     * @param int $id Route parameter value.
     */
    #[Route(path: '/view/{id}', name: 'view', patterns: ['id' => '\\d+'], pass: ['id'])]
    #[Middleware('rate-limit')]
    public function view(int $id): void
    {
    }

    /**
     * Action fixture used to verify method-level extension overrides.
     */
    #[Route(path: '/feed', name: 'feed')]
    #[Extensions(['xml'])]
    public function feed(): void
    {
    }

    /**
     * Action fixture used to verify inferred pass parameter ordering.
     *
     * @param string $slug Route slug value.
     * @param int $id Route identifier value.
     */
    public function reorder(string $slug, int $id): void
    {
    }
}

<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Attribute\Enum\RequestToDtoSource;
use Cake\Controller\Attribute\RequestToDto;
use Cake\Controller\Controller;
use Cake\Event\EventManagerInterface;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use stdClass;
use TestApp\Dto\RequestDataDto;
use TestApp\ReflectionDependency;

/**
 * DependenciesController class
 */
class DependenciesController extends Controller
{
    public ?stdClass $inject;

    public function __construct(
        ?ServerRequest $request = null,
        ?string $name = null,
        ?EventManagerInterface $eventManager = null,
        ?stdClass $inject = null,
    ) {
        parent::__construct($request, $name, $eventManager);
        $this->inject = $inject;
    }

    /**
     * @return \Cake\Http\Response
     */
    public function requiredString(string $str): Response
    {
        return $this->response->withStringBody(json_encode(compact('str')));
    }

    /**
     * @return \Cake\Http\Response
     */
    public function optionalString(string $str = 'default val'): Response
    {
        return $this->response->withStringBody(json_encode(compact('str')));
    }

    public function requiredTyped(float $one, int $two, bool $three, array $four): Response
    {
        return $this->response->withStringBody(json_encode(
            compact('one', 'two', 'three', 'four'),
            JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    public function optionalTyped(float $one = 1.0, int $two = 2, bool $three = true): Response
    {
        return $this->response->withStringBody(json_encode(compact('one', 'two', 'three'), JSON_PRESERVE_ZERO_FRACTION));
    }

    public function unsupportedTyped(iterable $one): Response
    {
        return $this->response->withStringBody(json_encode(compact('one')));
    }

    public function typedUnion(string|int $one): Response
    {
        return $this->response->withStringBody(json_encode(compact('one')));
    }

    /**
     * @param mixed $any
     * @return \Cake\Http\Response
     */
    public function optionalDep($any = null, ?string $str = null, ?stdClass $dep = null): Response
    {
        return $this->response->withStringBody(json_encode(compact('dep', 'any', 'str')));
    }

    /**
     * @param \TestApp\ReflectionDependency $dep
     * @return \Cake\Http\Response
     */
    public function reflectionDep(ReflectionDependency $dep): Response
    {
        return $this->response->withStringBody(json_encode(compact('dep')));
    }

    /**
     * @param mixed $any
     * @return \Cake\Http\Response
     */
    public function requiredDep(stdClass $dep, $any = null, ?string $str = null): Response
    {
        return $this->response->withStringBody(json_encode(compact('dep', 'any', 'str')));
    }

    public function requestDto(
        #[RequestToDto]
        RequestDataDto $dto,
    ): Response {
        return $this->response->withStringBody(json_encode($dto->toArray()));
    }

    public function requestDtoBody(
        #[RequestToDto(source: RequestToDtoSource::Body)]
        RequestDataDto $dto,
    ): Response {
        return $this->response->withStringBody(json_encode($dto->toArray()));
    }

    public function requestDtoQuery(
        #[RequestToDto(source: RequestToDtoSource::Query)]
        RequestDataDto $dto,
    ): Response {
        return $this->response->withStringBody(json_encode($dto->toArray()));
    }

    public function requestDtoRequest(
        #[RequestToDto(source: RequestToDtoSource::Request)]
        RequestDataDto $dto,
    ): Response {
        return $this->response->withStringBody(json_encode($dto->toArray()));
    }

    /**
     * @return \Cake\Http\Response
     */
    public function variadic(): Response
    {
        return $this->response->withStringBody(json_encode(['args' => func_get_args()]));
    }

    /**
     * @return \Cake\Http\Response
     */
    public function spread(string ...$args): Response
    {
        return $this->response->withStringBody(json_encode(['args' => $args]));
    }

    /**
     * @param mixed $one
     * @return \Cake\Http\Response
     */
    public function requiredParam($one): Response
    {
        return $this->response->withStringBody(json_encode(compact('one')));
    }
}

<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use SymSvel\Module\Auth\Identity\RequestPrincipalResolver;
use SymSvel\Module\Menus\Navigation\AuthenticatedMenuResolver;

final readonly class AuthenticatedMenusController
{
    public function __construct(private AuthenticatedMenuResolver $menus, private ?RequestPrincipalResolver $identity = null) {}

    #[Route('/apibo/menus/runtime/{locale<[a-z]{2,4}>}/{placement<[a-z][a-z0-9_.-]*>}',name:'symsvel_menus_bo_runtime',methods:['GET'],format:'json')]
    public function bo(Request $request,string $locale,string $placement): JsonResponse
    {
        return $this->resolve($request,'bo',$locale,$placement);
    }

    #[Route('/api/menus/runtime/{locale<[a-z]{2,4}>}/{placement<[a-z][a-z0-9_.-]*>}',name:'symsvel_menus_app_runtime',methods:['GET'],format:'json')]
    public function app(Request $request,string $locale,string $placement): JsonResponse
    {
        return $this->resolve($request,'app',$locale,$placement);
    }

    private function resolve(Request $request,string $scope,string $locale,string $placement): JsonResponse
    {
        if ($this->identity === null) {
            return self::reply(['error'=>['code'=>'unavailable']],503);
        }
        $subject = $this->identity->resolveRequest($request,$scope,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
        if ($subject === null || $subject->context !== $scope) {
            return self::reply(['error'=>['code'=>'unauthorized']],401);
        }
        $data = $this->menus->resolve($request,$subject,$locale,$placement);
        return $data === null ? self::reply(['error'=>['code'=>'not_found']],404) : self::reply(['data'=>$data],200);
    }

    private static function reply(array $data,int $status): JsonResponse
    {
        $response = new JsonResponse($data,$status);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}

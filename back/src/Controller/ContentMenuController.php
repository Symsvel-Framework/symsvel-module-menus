<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Menus\Navigation\EditorialMenuMembership;

#[Route('/apibo/menus/content/{id<[a-f0-9]{32}>}',name:'symsvel_menus_content_')]
final readonly class ContentMenuController
{
    public function __construct(private BoAccessGate $gate,private EditorialMenuMembership $membership) {}

    #[Route('',name:'read',methods:['GET'])]
    public function read(Request $request,string $id): JsonResponse
    {
        return $this->run($request,'list',fn () => $this->membership->read($id));
    }

    #[Route('',name:'replace',methods:['PUT'])]
    public function replace(Request $request,string $id): JsonResponse
    {
        return $this->run($request,'edit',function () use ($request,$id): ?array {
            if (strtolower(trim(explode(';',$request->headers->get('Content-Type',''))[0]))!=='application/json'
                || strlen($request->getContent())>16000) throw new \InvalidArgumentException();
            $body=json_decode($request->getContent(),true,8,JSON_THROW_ON_ERROR);
            if (!is_array($body) || count($body)!==1 || !is_array($body['selection'] ?? null)) throw new \InvalidArgumentException();
            return $this->membership->replace($id,$body['selection']);
        });
    }

    private function run(Request $request,string $action,callable $operation): JsonResponse
    {
        $menu=$this->gate->check($request,'menus',$action);
        if (!$menu->allowed()) return self::failure($menu->status);
        $content=$this->gate->check($request,'contents',$action);
        if (!$content->allowed()) return self::failure($content->status);
        if ($menu->actorId!==$content->actorId) return self::failure(401);
        try {
            $data=$operation();
            return $data===null?self::failure(404):self::response(['data'=>$data],200);
        } catch (\InvalidArgumentException | \JsonException) {
            return self::failure(400);
        } catch (\DomainException | UniqueConstraintViolationException) {
            return self::failure(409);
        }
    }

    private static function failure(int $status): JsonResponse
    {
        return self::response(['error'=>['code'=>match($status){
            400=>'invalid_request',401=>'unauthorized',403=>'forbidden',404=>'not_found',409=>'conflict',default=>'unavailable',
        }]],$status);
    }

    private static function response(array $body,int $status): JsonResponse
    {
        $response=new JsonResponse($body,$status);
        $response->headers->set('Cache-Control','no-store');
        return $response;
    }
}

<?php
declare(strict_types=1);
namespace App\Controller;
use App\Persistence\ScreenGuardRepository;
use App\Persistence\FamilyRepository;
use App\Security\GuardianUser;
use App\Security\StudentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response,JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use RuntimeException;

final class ScreenGuardController extends AbstractController
{
    private function family(FamilyRepository $families): int {
        $u=$this->getUser();
        if(!$u instanceof GuardianUser||!($id=$families->forGuardian($u->getId())))throw $this->createAccessDeniedException();
        return $id;
    }
    #[Route('/famille/screenguard',name:'app_sg_family',methods:['GET','POST'])]
    #[IsGranted('ROLE_PARENT')]
    public function familyPage(Request $r,FamilyRepository $families,ScreenGuardRepository $sg): Response {
        $f=$this->family($families); if(!$sg->ready())return new Response('Migration ScreenGuard non installée.',503);
        $token=null;
        if($r->isMethod('POST')){
            if(!$this->isCsrfTokenValid('sg_family',$r->request->getString('_csrf_token')))throw $this->createAccessDeniedException();
            try {
                switch($r->request->getString('action')){
                    case 'enable': $sg->enable($f,$r->request->getBoolean('enabled')); break;
                    case 'token': $token=$sg->issueToken($f); break;
                    case 'revoke': $sg->revoke($f); break;
                    case 'map':
                        $cap=$r->request->getString('cap'); $id=$r->request->getString('learner');
                        if(!ctype_digit($cap)||!ctype_digit($id))throw new RuntimeException('Valeur invalide.');
                        $sg->map($f,(int)$id,strtolower(trim($r->request->getString('profile'))),(int)$cap); break;
                    default: throw new RuntimeException('Action inconnue.');
                }
                $this->addFlash('success','Configuration enregistrée.');
            }catch(RuntimeException $e){$this->addFlash('error',$e instanceof \PDOException?'Configuration refusée.':$e->getMessage());}
            if($token===null)return $this->redirectToRoute('app_sg_family');
        }
        $response=$this->render('family/screenguard.html.twig',array_merge($sg->familyStatus($f),['token'=>$token]));
        $response->headers->set('Cache-Control','private, no-store'); return $response;
    }
    #[Route('/eleve/screenguard',name:'app_sg_transfer',methods:['POST'])]
    #[IsGranted('ROLE_ELEVE')]
    public function transfer(Request $r,ScreenGuardRepository $sg): Response {
        $u=$this->getUser();
        if(!$u instanceof StudentUser||!$this->isCsrfTokenValid('sg_transfer',$r->request->getString('_csrf_token')))throw $this->createAccessDeniedException();
        try {
            $n=$r->request->getString('minutes');
            if(!ctype_digit($n))throw new RuntimeException('Nombre invalide.');
            $sg->request($u->getId(),$u->getLearnerId(),(int)$n,$r->request->getString('request_id'));
            $this->addFlash('success','Demande enregistrée. Attendre la confirmation du transfert.');
        }catch(RuntimeException $e){$this->addFlash('error',$e instanceof \PDOException?'Transfert indisponible.':$e->getMessage());}
        return $this->redirectToRoute('app_student_dashboard');
    }
    #[Route('/api/screenguard/v1/poll',name:'app_sg_poll',methods:['POST'])]
    public function poll(Request $r,ScreenGuardRepository $sg): JsonResponse {
        return $this->api($r,$sg,fn($token)=>['transfers'=>$sg->poll($token)]);
    }
    #[Route('/api/screenguard/v1/ack',name:'app_sg_ack',methods:['POST'])]
    public function ack(Request $r,ScreenGuardRepository $sg): JsonResponse {
        return $this->api($r,$sg,function($token)use($r,$sg){
            $p=$r->toArray();
            if(!is_string($p['id']??null)||!is_string($p['state']??null)||(!is_null($p['remote_id']??null)&&!is_string($p['remote_id'])))throw new RuntimeException('Requête invalide.');
            $sg->ack($token,$p['id'],$p['state'],$p['remote_id']??null); return ['ok'=>true];
        });
    }
    private function api(Request $r,ScreenGuardRepository $sg,callable $fn): JsonResponse {
        if(!$sg->ready())return new JsonResponse(['error'=>'unavailable'],503,['Cache-Control'=>'no-store']);
        if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$r->headers->get('Authorization',''),$m))return new JsonResponse(['error'=>'unauthorized'],401,['Cache-Control'=>'no-store']);
        try{return new JsonResponse($fn($m[1]),200,['Cache-Control'=>'no-store']);}
        catch(\Throwable $e){return new JsonResponse(['error'=>'request refused'],$e instanceof \PDOException?503:($e->getMessage()==='Authentification refusée.'?401:409),['Cache-Control'=>'no-store']);}
    }
}

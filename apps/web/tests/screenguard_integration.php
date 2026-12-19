<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Infrastructure\Database\DatabaseConnection;
use App\Persistence\{ScreenGuardRepository,ScreenTimeRepository,FamilyRepository,LearnerRepository};
if(getenv('LOGIQUE_CI_SCHEMA_TEST')!=='YES_TEST_DATABASE_ONLY'||getenv('LOGIQUE_DB_NAME')!=='ci_logique_progressive')throw new RuntimeException('CI only');
function check(bool $ok,string $m):void {if(!$ok)throw new RuntimeException($m);}
function refused(callable $f):void {try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException('Operation unexpectedly accepted');}
$d=new DatabaseConnection();$db=$d->connect();
$sg=new ScreenGuardRepository($d);
check(!$sg->ready(),'Migration not yet installed');
$sql=file_get_contents(dirname(__DIR__).'/database/migrations/005_screenguard_integration.sql');
foreach(preg_split('/;\s*(?:\r?\n|$)/',$sql) as $q)if(trim($q)!=='')$db->exec($q);
check($sg->ready(),'Migration missing');
$parent=(int)$db->query("SELECT id FROM lp_account WHERE login='test-parent-a'")->fetchColumn();
$family=(int)$db->query("SELECT family_id FROM lp_family_member WHERE account_id=$parent")->fetchColumn();
$learner=(int)$db->query("SELECT learner_id FROM lp_family_learner WHERE family_id=$family LIMIT 1")->fetchColumn();
check($parent>0&&$family>0&&$learner>0,'Missing fixtures');
$db->exec("INSERT INTO lp_account(login,password_hash,role) VALUES ('sg-ci-child','not-a-login','learner')");
$actor=(int)$db->lastInsertId();
$db->exec("UPDATE lp_learner SET linked_account_id=$actor WHERE id=$learner");
$db->exec("INSERT INTO lp_screen_wallet(learner_id,balance_minutes,earned_total,spent_total) VALUES ($learner,100,100,0) ON DUPLICATE KEY UPDATE balance_minutes=100,earned_total=100,spent_total=0");
$screen=new ScreenTimeRepository($d,new LearnerRepository($d,new FamilyRepository($d)));
$profile='12345678-1234-1234-1234-123456789abc';
$remote='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$id=str_repeat('a',32);$id2=str_repeat('b',32);
check($sg->studentStatus($learner)===null,'Enabled by default');
$sg->map($family,$learner,$profile,60);
$overview=$sg->transferOverviewForLearner($learner);
check($overview['daily_cap']===60 && $overview['available']===60
    && $overview['allocated_today']===0,
    'Le plafond ScreenGuard ne dépend pas des gains quotidiens de la banque');
$familyOverview=$sg->familyStatus($family);
check((int)$familyOverview['profiles'][0]['balance_minutes']===100
    && $familyOverview['profiles'][0]['available_from_cagnotte']===60,
    'Le parent doit voir le solde de cagnotte distinct du plafond de transfert');
$token=$sg->issueToken($family);
$sg->poll($token);
refused(fn()=>$sg->request($actor,$learner,30,$id));
$sg->enable($family,true);
refused(fn()=>$sg->request($parent,$learner,30,$id));
$sg->request($actor,$learner,30,$id);
$sg->request($actor,$learner,30,$id);
refused(fn()=>$sg->request($actor,$learner,31,$id2));
refused(fn()=>$screen->spendForGuardian($parent,$learner,71,'reserved'));
check($sg->studentStatus($learner)['reserved']===30,'Double reservation');
$rows=$sg->poll($token);
check(count($rows)===1&&$rows[0]['may_send']===true,'First dispatch');
check($sg->poll($token)[0]['may_send']===false,'Duplicate send permission');
$sg->ack($token,$id,'uncertain',null);
refused(fn()=>$sg->revoke($family));
$sg->ack($token,$id,'confirmed',$remote);
$sg->ack($token,$id,'confirmed',$remote);
check($screen->statusForLearner($learner)['balance']===70,'Exactly one debit');
check($sg->studentStatus($learner)['available']===30,'Daily cap');
// Une grosse cagnotte peut alimenter quotidiennement ScreenGuard sans nouveau défi.
// Le solde en banque et l'enveloppe quotidienne sont toujours indépendants.
$db->exec("UPDATE lp_screen_wallet SET balance_minutes=6000,earned_total=6030
           WHERE learner_id=$learner");
$longTerm=$sg->transferOverviewForLearner($learner);
check($longTerm['daily_cap']===60
    && $longTerm['allocated_today']===30
    && $longTerm['available']===30,
    'Une grande réserve ne doit pas relever le plafond quotidien ScreenGuard');
$sg->request($actor,$learner,10,$id2);
$sg->enable($family,false);
check(count($sg->poll($token))===0,'Disabled pending transfer dispatched');
check($screen->statusForLearner($learner)['balance']===6000,'Cancelled debit');
$sg->revoke($family);
refused(fn()=>$sg->poll($token));
// Remove only test-generated rows, restore reusable CI fixture.
$db->exec("DELETE FROM lp_sg_transfer WHERE learner_id=$learner");
$db->exec("DELETE FROM lp_sg_profile WHERE learner_id=$learner");
$db->exec("DELETE FROM lp_sg_controller WHERE family_id=$family");
$db->exec("DELETE FROM lp_screen_ledger WHERE learner_id=$learner AND actor_account_id=$actor");
$db->exec("UPDATE lp_screen_wallet SET balance_minutes=0,earned_total=0,spent_total=0 WHERE learner_id=$learner");
$db->exec("UPDATE lp_learner SET linked_account_id=NULL WHERE id=$learner");
$db->exec("DELETE FROM lp_account WHERE id=$actor");
echo "OK: ScreenGuard transfer, cap, reservation, dispatch and acknowledgement.\n";

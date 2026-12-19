<?php
declare(strict_types=1);
namespace App\Persistence;

use App\Infrastructure\Database\DatabaseConnection;
use PDO;
use RuntimeException;
use Throwable;
use DateTimeImmutable;
use DateTimeZone;

final class ScreenGuardRepository
{
    public function __construct(private readonly DatabaseConnection $database) {}
    private function db(): PDO { return $this->database->connect(); }
    private function query(string $sql, array $args=[]): \PDOStatement {
        $q=$this->db()->prepare($sql); $q->execute($args); return $q;
    }
    public function ready(): bool {
        return (int)$this->query("SELECT COUNT(*) FROM lp_schema_migration WHERE version='005_screenguard_integration'")->fetchColumn()===1;
    }
    private function tx(callable $fn): mixed {
        $db=$this->db(); $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'); $db->beginTransaction();
        try { $r=$fn(); $db->commit(); return $r; }
        catch(Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    private function today(): string { return (new DateTimeImmutable('now',new DateTimeZone('Europe/Paris')))->format('Y-m-d'); }
    private function lockFamily(int $f): void {
        if(!$this->query('SELECT id FROM lp_family WHERE id=? FOR UPDATE',[$f])->fetchColumn()) throw new RuntimeException('Famille inconnue.');
    }
    private function lockLearner(int $l): void { $this->query('SELECT id FROM lp_learner WHERE id=? FOR UPDATE',[$l]); }
    private function controller(int $f): array {
        return $this->query('SELECT enabled,token_hash IS NOT NULL AS paired,last_seen, COALESCE(last_seen >= UTC_TIMESTAMP()-INTERVAL 30 SECOND,0) AS online FROM lp_sg_controller WHERE family_id=?',[$f])->fetch() ?: ['enabled'=>0,'paired'=>0,'online'=>0,'last_seen'=>null];
    }
    public function familyStatus(int $f): array {
        $profiles=$this->query(
            'SELECT l.id,l.display_name,p.profile_id,p.daily_cap,
                    COALESCE(w.balance_minutes,0) AS balance_minutes
             FROM lp_family_learner fl
             JOIN lp_learner l ON l.id=fl.learner_id
             LEFT JOIN lp_sg_profile p ON p.learner_id=l.id
             LEFT JOIN lp_screen_wallet w ON w.learner_id=l.id
             WHERE fl.family_id=? ORDER BY l.id',[$f]
        )->fetchAll();
        $day=$this->today();
        foreach($profiles as &$child){
            $a=$this->amounts((int)$child['id'],$day);
            $cap=(int)($child['daily_cap']??0);
            $balance=(int)$child['balance_minutes'];
            $child['allocated_today']=$a['daily'];
            $child['reserved_minutes']=$a['reserved'];
            $child['remaining_cap']=max(0,$cap-$a['daily']);
            $child['available_from_cagnotte']=max(0,min($balance-$a['reserved'],$cap-$a['daily']));
        }
        unset($child);
        return ['controller'=>$this->controller($f),'profiles'=>$profiles,
        'history'=>$this->query('SELECT t.*,l.display_name FROM lp_sg_transfer t JOIN lp_learner l ON l.id=t.learner_id WHERE t.family_id=? ORDER BY t.created_at DESC LIMIT 50',[$f])->fetchAll()];
    }

    /**
     * Lecture seule, uniquement après vérification des droits parentaux par
     * le contrôleur. Aucune condition relative aux gains de la journée.
     */
    public function transferOverviewForLearner(int $learnerId): ?array
    {
        if(!$this->ready() || !($p=$this->mapping($learnerId))) return null;
        $controller=$this->controller((int)$p['family_id']);
        $a=$this->amounts($learnerId,$this->today());
        $balance=(int)$this->query(
            'SELECT balance_minutes FROM lp_screen_wallet WHERE learner_id=?',
            [$learnerId]
        )->fetchColumn();
        $cap=(int)$p['daily_cap'];
        return [
            'enabled'=>(bool)$controller['enabled'],
            'online'=>(bool)$controller['online'],
            'daily_cap'=>$cap,
            'allocated_today'=>$a['daily'],
            'reserved'=>$a['reserved'],
            'available'=>max(0,min($balance-$a['reserved'],$cap-$a['daily'])),
        ];
    }
    public function enable(int $f,bool $enabled): void {
        $this->tx(function()use($f,$enabled){
            $this->lockFamily($f);
            $this->query('INSERT INTO lp_sg_controller(family_id,enabled) VALUES (?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled)',[$f,(int)$enabled]);
            if(!$enabled) $this->query("UPDATE lp_sg_transfer SET state='cancelled' WHERE family_id=? AND state='pending'",[$f]);
        });
    }
    public function issueToken(int $f): string {
        return $this->tx(function()use($f){
            $this->lockFamily($f);
            if($this->query("SELECT COUNT(*) FROM lp_sg_transfer WHERE family_id=? AND state IN ('dispatched','uncertain')",[$f])->fetchColumn()>0) throw new RuntimeException('Résoudre les transferts en cours avant de renouveler le jeton.');
            $this->query("UPDATE lp_sg_transfer SET state='cancelled' WHERE family_id=? AND state='pending'",[$f]);
            $token=bin2hex(random_bytes(32));
            $this->query('INSERT INTO lp_sg_controller(family_id,token_hash) VALUES (?,?) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),last_seen=NULL',[$f,hash('sha256',$token)]);
            return $token;
        });
    }
    public function revoke(int $f): void {
        $this->tx(function()use($f){
            $this->lockFamily($f);
            if($this->query("SELECT COUNT(*) FROM lp_sg_transfer WHERE family_id=? AND state IN ('dispatched','uncertain')",[$f])->fetchColumn()>0) throw new RuntimeException('Résoudre les transferts en cours avant révocation.');
            $this->query("UPDATE lp_sg_transfer SET state='cancelled' WHERE family_id=? AND state='pending'",[$f]);
            $this->query('UPDATE lp_sg_controller SET enabled=0,token_hash=NULL,last_seen=NULL WHERE family_id=?',[$f]);
        });
    }
    public function map(int $f,int $l,string $p,int $cap): void {
        if(!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$p)||$cap<0||$cap>1440) throw new RuntimeException('UUID ou plafond invalide.');
        $this->tx(function()use($f,$l,$p,$cap){
            $this->lockFamily($f); $this->lockLearner($l);
            if(!$this->query('SELECT learner_id FROM lp_family_learner WHERE family_id=? AND learner_id=?',[$f,$l])->fetchColumn()) throw new RuntimeException('Profil non autorisé.');
            if($this->query("SELECT COUNT(*) FROM lp_sg_transfer WHERE learner_id=? AND state IN ('pending','dispatched','uncertain')",[$l])->fetchColumn()>0) throw new RuntimeException('Transfert en cours.');
            $other=$this->query('SELECT learner_id FROM lp_sg_profile WHERE family_id=? AND profile_id=?',[$f,$p])->fetchColumn();
            if($other!==false && (int)$other!==$l) throw new RuntimeException('Profil ScreenGuard déjà associé.');
            $this->query('INSERT INTO lp_sg_profile(learner_id,family_id,profile_id,daily_cap) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE profile_id=VALUES(profile_id),daily_cap=VALUES(daily_cap)',[$l,$f,$p,$cap]);
        });
    }
    private function mapping(int $l): ?array {
        return $this->query('SELECT p.* FROM lp_sg_profile p JOIN lp_family_learner fl ON fl.family_id=p.family_id AND fl.learner_id=p.learner_id WHERE p.learner_id=?',[$l])->fetch()?:null;
    }
    private function amounts(int $l,string $day): array {
        $r=$this->query("SELECT COALESCE(SUM(CASE WHEN state IN ('pending','dispatched','uncertain') THEN minutes ELSE 0 END),0) reserved, COALESCE(SUM(CASE WHEN target_date=? AND state<>'cancelled' THEN minutes ELSE 0 END),0) daily FROM lp_sg_transfer WHERE learner_id=?",[$day,$l])->fetch();
        return ['reserved'=>(int)$r['reserved'],'daily'=>(int)$r['daily']];
    }
    public function studentStatus(int $l): ?array {
        if(!$this->ready()||!($p=$this->mapping($l))) return null;
        $c=$this->controller((int)$p['family_id']); if(!$c['enabled']) return null;
        $a=$this->amounts($l,$this->today());
        $balance=(int)$this->query('SELECT balance_minutes FROM lp_screen_wallet WHERE learner_id=?',[$l])->fetchColumn();
        return array_merge($a,['online'=>(bool)$c['online'],'cap'=>(int)$p['daily_cap'],'available'=>max(0,min($balance-$a['reserved'],(int)$p['daily_cap']-$a['daily'])),
        'history'=>$this->query('SELECT id,target_date,minutes,state FROM lp_sg_transfer WHERE learner_id=? ORDER BY created_at DESC LIMIT 10',[$l])->fetchAll()]);
    }
    public function request(int $actor,int $l,int $minutes,string $id): void {
        if(!$this->ready()||$minutes<1||$minutes>1440||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Demande invalide.');
        $this->tx(function()use($actor,$l,$minutes,$id){
            $p=$this->mapping($l); if(!$p) throw new RuntimeException('Profil non associé.');
            $f=(int)$p['family_id']; $this->lockFamily($f); $this->lockLearner($l);
            $p=$this->mapping($l);
            if(!$p||(int)$p['family_id']!==$f||!$this->query("SELECT l.id FROM lp_learner l JOIN lp_account a ON a.id=l.linked_account_id WHERE l.id=? AND a.id=? AND a.role='learner' AND a.enabled=1",[$l,$actor])->fetchColumn()) throw new RuntimeException('Profil non autorisé.');
            $old=$this->query('SELECT learner_id,minutes FROM lp_sg_transfer WHERE id=?',[$id])->fetch();
            if($old){if((int)$old['learner_id']===$l&&(int)$old['minutes']===$minutes)return; throw new RuntimeException('Référence déjà utilisée.');}
            $c=$this->controller($f);
            if(!$c['enabled']||!$c['paired']||!$c['online']) throw new RuntimeException('Contrôleur indisponible.');
            $day=$this->today(); $a=$this->amounts($l,$day);
            $balance=(int)$this->query('SELECT balance_minutes FROM lp_screen_wallet WHERE learner_id=? FOR UPDATE',[$l])->fetchColumn();
            if($minutes>min($balance-$a['reserved'],(int)$p['daily_cap']-$a['daily'])) throw new RuntimeException('Solde ou plafond insuffisant.');
            $this->query("INSERT INTO lp_sg_transfer(id,family_id,learner_id,actor_id,profile_id,target_date,minutes,state) VALUES (?,?,?,?,?,?,?,'pending')",[$id,$f,$l,$actor,$p['profile_id'],$day,$minutes]);
        });
    }
    private function authenticate(string $token): int {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new RuntimeException('Authentification refusée.');
        $hash=hash('sha256',$token);
        $f=(int)$this->query('SELECT family_id FROM lp_sg_controller WHERE token_hash=?',[$hash])->fetchColumn();
        if(!$f) throw new RuntimeException('Authentification refusée.');
        $this->lockFamily($f);
        if(!$this->query('SELECT family_id FROM lp_sg_controller WHERE family_id=? AND token_hash=?',[$f,$hash])->fetchColumn()) throw new RuntimeException('Authentification refusée.');
        return $f;
    }
    public function poll(string $token): array {
        return $this->tx(function()use($token){
            $f=$this->authenticate($token); $day=$this->today();
            $this->query('UPDATE lp_sg_controller SET last_seen=UTC_TIMESTAMP() WHERE family_id=?',[$f]);
            $this->query("UPDATE lp_sg_transfer SET state='cancelled' WHERE family_id=? AND state='pending' AND target_date<>?",[$f,$day]);
            $fresh=[];
            if($this->controller($f)['enabled']){
                $fresh=$this->query("SELECT id FROM lp_sg_transfer WHERE family_id=? AND state='pending' AND target_date=?",[$f,$day])->fetchAll(PDO::FETCH_COLUMN);
                $this->query("UPDATE lp_sg_transfer SET state='dispatched' WHERE family_id=? AND state='pending' AND target_date=?",[$f,$day]);
            }
            $rows=$this->query("SELECT id,profile_id,target_date,minutes,state FROM lp_sg_transfer WHERE family_id=? AND state IN ('dispatched','uncertain') ORDER BY created_at,id",[$f])->fetchAll();
            foreach($rows as &$row) $row['may_send']=in_array($row['id'],$fresh,true);
            unset($row);
            return $rows;
        });
    }
    public function ack(string $token,string $id,string $state,?string $remote): void {
        $this->tx(function()use($token,$id,$state,$remote){
            $f=$this->authenticate($token);
            $t=$this->query('SELECT * FROM lp_sg_transfer WHERE id=? AND family_id=?',[$id,$f])->fetch();
            if(!$t) throw new RuntimeException('Transfert inconnu.');
            if($t['state']===$state && ($state!=='confirmed'||$t['remote_id']===$remote))return;
            if(!in_array($t['state'],['dispatched','uncertain'],true)||!in_array($state,['confirmed','cancelled','uncertain'],true)) throw new RuntimeException('Transition interdite.');
            $l=(int)$t['learner_id']; $this->lockLearner($l);
            if($state==='confirmed'){
                if(!$remote||!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$remote))throw new RuntimeException('Référence ScreenGuard invalide.');
                $n=(int)$t['minutes'];
                $q=$this->query('UPDATE lp_screen_wallet SET balance_minutes=balance_minutes-?,spent_total=spent_total+? WHERE learner_id=? AND balance_minutes>=?',[$n,$n,$l,$n]);
                if($q->rowCount()!==1)throw new RuntimeException('Réservation incohérente.');
                $this->query("INSERT INTO lp_screen_ledger(learner_id,kind,amount_minutes,actor_account_id,note) VALUES (?,'spend',?,?,?)",[$l,-$n,$t['actor_id'],'ScreenGuard LP:'.$id]);
            }
            $this->query('UPDATE lp_sg_transfer SET state=?,remote_id=? WHERE id=?',[$state,$state==='confirmed'?$remote:null,$id]);
        });
    }
}

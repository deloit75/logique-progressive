<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Exercise\GradeChallengeCatalog;
use App\Infrastructure\Database\DatabaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Banque de minutes de loisir par profil. Aucun droit de temps d'ecran n'est
 * donne directement aux appareils : le parent debite le solde manuellement.
 *
 * Tous les changements sont serialises sur lp_learner.id FOR UPDATE et
 * partagent la transaction PDO du stockage des tentatives.
 */
final class ScreenTimeRepository
{
    public const MIGRATION = '003_screen_minutes';
    public const LIMITS_MIGRATION = '004_unlimited_screen_minutes';
    public const ADVANCED_BONUS_MIGRATION = '006_advanced_grade_bonus';
    // Capacité technique des colonnes INT signées du journal, pas un plafond parental.
    public const MAX_MINUTES = 2147483647;

    public function __construct(
        private readonly DatabaseConnection $database,
        private readonly LearnerRepository $learners,
    ) {
    }

    public function isReady(): bool
    {
        return (int) $this->database->connect()->query(
            "SELECT COUNT(*) FROM lp_schema_migration
             WHERE version = '003_screen_minutes'"
        )->fetchColumn() === 1;
    }

    /** Migration 004 : zéro signifie « sans limite » pour les trois plafonds. */
    public function limitsReady(): bool
    {
        return $this->isReady() && (int) $this->database->connect()->query(
            "SELECT COUNT(*) FROM lp_schema_migration
             WHERE version = '004_unlimited_screen_minutes'"
        )->fetchColumn() === 1;
    }

    /** Migration additive 006 : bonus progressif selon l'écart de classes. */
    public function advancedBonusReady(): bool
    {
        return $this->limitsReady() && (int) $this->database->connect()->query(
            "SELECT COUNT(*) FROM lp_schema_migration
             WHERE version = '006_advanced_grade_bonus'"
        )->fetchColumn() === 1;
    }

    /** @return array<string,int|bool> */
    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'minutes_3' => 1,
            'minutes_4' => 3,
            'minutes_5' => 5,
            'bonus_every' => 4,
            'bonus_minutes' => 5,
            'advanced_grade_bonus_minutes' => 0,
            'daily_minutes_cap' => 30,
            // Colonnes héritées du schéma 003, désormais toujours illimitées.
            'daily_exercise_cap' => 0,
            'balance_cap' => 0,
            'allow_lower_grades' => false,
        ];
    }

    /** @return array<string,int|bool> */
    public function rulesForLearner(int $learnerId): array
    {
        $base = self::defaults();
        if ($learnerId < 1 || !$this->isReady()) {
            return $base;
        }

        $advancedColumn = $this->advancedBonusReady()
            ? 'advanced_grade_bonus_minutes'
            : '0 AS advanced_grade_bonus_minutes';
        $statement = $this->database->connect()->prepare(
            'SELECT enabled,minutes_3,minutes_4,minutes_5,
                    bonus_every,bonus_minutes,'.$advancedColumn.',
                    daily_minutes_cap,daily_exercise_cap,balance_cap,allow_lower_grades
             FROM lp_screen_rule WHERE learner_id = :learner'
        );
        $statement->execute(['learner' => $learnerId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $base;
        }

        foreach ($base as $key => $default) {
            $base[$key] = is_bool($default)
                ? (bool) $row[$key] : (int) $row[$key];
        }
        // Les plafonds de types de défis restent supprimés.
        // La cagnotte était illimitée depuis 004 : tant que 006 n'est pas
        // appliquée, les anciennes valeurs SQL sont toujours ignorées.
        $base['daily_exercise_cap'] = 0;
        if (!$this->advancedBonusReady()) {
            $base['balance_cap'] = 0;
        }

        return $base;
    }

    /**
     * @return array{ready:bool,limits_ready:bool,rules:array<string,int|bool>,balance:int,earned_total:int,
     * spent_total:int,earned_today:int,credited_today:int,entries:list<array<string,mixed>>}
     */
    public function statusForLearner(int $learnerId): array
    {
        $ready = $this->isReady();
        $result = [
            'ready' => $ready, 'limits_ready' => $ready && $this->limitsReady(),
            'advanced_bonus_ready' => $ready && $this->advancedBonusReady(),
            'rules' => self::defaults(),
            'balance' => 0, 'earned_total' => 0, 'spent_total' => 0,
            'earned_today' => 0, 'credited_today' => 0, 'entries' => [],
        ];
        if (!$ready || $learnerId < 1) {
            return $result;
        }
        $result['rules'] = $this->rulesForLearner($learnerId);
        $db = $this->database->connect();
        $query = $db->prepare(
            'SELECT balance_minutes,earned_total,spent_total
             FROM lp_screen_wallet WHERE learner_id = :learner'
        );
        $query->execute(['learner' => $learnerId]);
        $wallet = $query->fetch(PDO::FETCH_ASSOC);
        if ($wallet !== false) {
            $result['balance'] = (int) $wallet['balance_minutes'];
            $result['earned_total'] = (int) $wallet['earned_total'];
            $result['spent_total'] = (int) $wallet['spent_total'];
        }

        $date = self::today();
        $query = $db->prepare(
            "SELECT COUNT(*) AS credited_today, COALESCE(SUM(amount_minutes),0) AS earned_today
             FROM lp_screen_ledger
             WHERE learner_id = :learner AND kind = 'earn' AND credit_day = :day"
        );
        $query->execute(['learner' => $learnerId, 'day' => $date]);
        $daily = $query->fetch(PDO::FETCH_ASSOC);
        $result['earned_today'] = (int) $daily['earned_today'];
        $result['credited_today'] = (int) $daily['credited_today'];

        $query = $db->prepare(
            'SELECT kind,amount_minutes,credit_day,template_slug,stars,
                    base_minutes,bonus_minutes,note,created_at
             FROM lp_screen_ledger
             WHERE learner_id = :learner
             ORDER BY id DESC LIMIT 25'
        );
        $query->execute(['learner' => $learnerId]);
        $result['entries'] = $query->fetchAll(PDO::FETCH_ASSOC);

        return $result;
    }

    /**
     * Les choix du parent s'appliquent uniquement aux nouvelles corrections.
     * @param array<string,int|bool> $new
     */
    public function configureForGuardian(int $guardianId, int $learnerId, array $new): void
    {
        $this->assertGuardian($guardianId, $learnerId);
        $this->assertReady();
        if (!$this->limitsReady()) {
            throw new RuntimeException('Migration 004 nécessaire pour modifier les barèmes.');
        }
        if (!$this->advancedBonusReady()) {
            throw new RuntimeException('Migration 006 nécessaire pour enregistrer le nouveau barème.');
        }
        // Seul le quota des types de défis est historique et inopérant.
        // Le plafond de cagnotte est un choix facultatif : 0 = illimité.
        $new['daily_exercise_cap'] = 0;
        $settings = self::validateSettings($new);

        $db = $this->database->connect();
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $this->lockLearner($db, $learnerId);
            $sql = 'INSERT INTO lp_screen_rule
                (learner_id,enabled,minutes_3,minutes_4,minutes_5,bonus_every,
                 bonus_minutes,advanced_grade_bonus_minutes,
                 daily_minutes_cap,daily_exercise_cap,balance_cap,
                 allow_lower_grades,updated_by_account_id)
                VALUES (:learner,:enabled,:minutes_3,:minutes_4,:minutes_5,
                 :bonus_every,:bonus_minutes,:advanced_grade_bonus_minutes,
                 :daily_minutes_cap,:daily_exercise_cap,:balance_cap,
                 :allow_lower_grades,:actor)
                ON DUPLICATE KEY UPDATE
                 enabled=VALUES(enabled), minutes_3=VALUES(minutes_3),
                 minutes_4=VALUES(minutes_4),minutes_5=VALUES(minutes_5),
                 bonus_every=VALUES(bonus_every),bonus_minutes=VALUES(bonus_minutes),
                 advanced_grade_bonus_minutes=VALUES(advanced_grade_bonus_minutes),
                 daily_minutes_cap=VALUES(daily_minutes_cap),
                 daily_exercise_cap=VALUES(daily_exercise_cap),
                 balance_cap=VALUES(balance_cap),
                 allow_lower_grades=VALUES(allow_lower_grades),
                 updated_by_account_id=VALUES(updated_by_account_id)';
            $values = ['learner' => $learnerId, 'actor' => $guardianId];
            foreach ($settings as $key => $value) {
                $values[$key] = is_bool($value) ? (int) $value : $value;
            }
            $db->prepare($sql)->execute($values);
            $this->ensureWallet($db, $learnerId);
            if ($own) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Appelé uniquement APRES l'insertion serveur de lp_attempt, dans
     * la même transaction, une fois le profil verrouillé.
     *
     * @param array<string,int|string> $signedParameters
     * @return array{minutes:int,balance:int|null,reason:string}
     */
    public function creditAttempt(
        PDO $db, int $learnerId, int $attemptId, string $slug,
        int $stars, array $signedParameters,
    ): array {
        $none = ['minutes' => 0, 'balance' => null, 'reason' => ''];
        if (!$this->isReady()) {
            return $none;
        }
        if (!$db->inTransaction() || $learnerId < 1 || $attemptId < 1
            || $stars < 0 || $stars > 5) {
            throw new InvalidArgumentException('Crédit hors transaction ou tentative invalide.');
        }
        // Un jeton signé ne suffit pas : la tentative doit avoir été
        // réellement enregistrée pour le même élève et le même modèle.
        $query = $db->prepare(
            'SELECT 1 FROM lp_attempt
             WHERE id=:attempt AND learner_id=:learner
               AND template_slug=:slug AND stars=:stars'
        );
        $query->execute([
            'attempt' => $attemptId, 'learner' => $learnerId,
            'slug' => $slug, 'stars' => $stars,
        ]);
        if ($query->fetchColumn() === false) {
            throw new InvalidArgumentException('Tentative créditée incohérente.');
        }

        $rules = $this->rulesForLearner($learnerId);
        if (!$rules['enabled']) {
            return ['minutes' => 0, 'balance' => null, 'reason' => 'Barème désactivé'];
        }

        $query = $db->prepare('SELECT grade_level FROM lp_learner WHERE id=:learner');
        $query->execute(['learner' => $learnerId]);
        $learnerGrade = $query->fetchColumn();
        $challengeGrade = $signedParameters['grade'] ?? null;
        $grades = GradeChallengeCatalog::GRADES;
        $current = array_search($learnerGrade, $grades, true);
        $challenge = array_search($challengeGrade, $grades, true);
        if ($current === false || $challenge === false) {
            return ['minutes' => 0, 'balance' => null, 'reason' => 'Classe du défi non reconnue'];
        }
        if (!$rules['allow_lower_grades'] && $challenge < $current) {
            return ['minutes' => 0, 'balance' => null, 'reason' => 'Défi de révision hors barème'];
        }
        if ($stars < 3) {
            return ['minutes' => 0, 'balance' => null, 'reason' => 'Moins de trois étoiles'];
        }

        $base = (int) $rules['minutes_'.$stars];
        // Indices de classe issus du jeton HMAC et du profil en base. Une classe
        // au-dessus vaut un pas, deux classes au-dessus en valent deux, etc.
        // Aucun bonus pour le même niveau ou une classe inférieure.
        $gradeGap = max(0, $challenge - $current);
        $advancedBonus = min(
            self::MAX_MINUTES,
            $gradeGap * (int) $rules['advanced_grade_bonus_minutes'],
        );
        if ($base === 0 && $advancedBonus === 0
            && ((int) $rules['bonus_every'] === 0
                || $stars < 4 || (int) $rules['bonus_minutes'] === 0)) {
            return $none;
        }

        $day = self::today();
        $this->ensureWallet($db, $learnerId);
        $walletQ = $db->prepare(
            'SELECT balance_minutes,earned_total FROM lp_screen_wallet
             WHERE learner_id=:learner FOR UPDATE'
        );
        $walletQ->execute(['learner' => $learnerId]);
        $wallet = $walletQ->fetch(PDO::FETCH_ASSOC);
        $balance = (int) $wallet['balance_minutes'];
        $earnedTotal = (int) $wallet['earned_total'];

        $duplicate = $db->prepare(
            "SELECT id FROM lp_screen_ledger
             WHERE learner_id = :learner AND credit_day = :day
               AND template_slug = :slug AND kind = 'earn'"
        );
        $duplicate->execute(['learner' => $learnerId, 'day' => $day, 'slug' => $slug]);
        if ($duplicate->fetchColumn() !== false) {
            return ['minutes' => 0, 'balance' => $balance, 'reason' => 'Modèle déjà récompensé aujourd’hui'];
        }

        $query = $db->prepare(
            "SELECT COUNT(*) AS credited, COALESCE(SUM(amount_minutes),0) AS earned,
                COALESCE(SUM(CASE WHEN stars >= 4 THEN 1 ELSE 0 END),0) AS successes
             FROM lp_screen_ledger
             WHERE learner_id = :learner AND kind = 'earn' AND credit_day = :day"
        );
        $query->execute(['learner' => $learnerId, 'day' => $day]);
        $daily = $query->fetch(PDO::FETCH_ASSOC);
        // Aucune limite du nombre de types de défis rémunérés dans la journée.
        // L'unicité (élève, date, modèle) reste contrôlée juste au-dessus.
        $limitsReady = $this->limitsReady();
        $bonus = 0;
        $every = (int) $rules['bonus_every'];
        if ($stars >= 4 && $every > 0
            && ((int) $daily['successes'] + 1) % $every === 0) {
            $bonus = (int) $rules['bonus_minutes'];
        }

        $dailyCap = (int) $rules['daily_minutes_cap'];
        $walletCap = (int) $rules['balance_cap'];
        $allowance = min(
            $limitsReady && $dailyCap === 0
                ? self::MAX_MINUTES : max(0, $dailyCap - (int) $daily['earned']),
            // Le plafond de cagnotte est facultatif, sans effet rétroactif :
            // un solde déjà supérieur au plafond est conservé mais ne grossit plus.
            $walletCap === 0
                ? self::MAX_MINUTES : max(0, $walletCap - $balance),
            max(0, self::MAX_MINUTES - $earnedTotal),
            max(0, self::MAX_MINUTES - $balance)
        );
        $basePaid = min($base, $allowance);
        $periodicPaid = min($bonus, $allowance - $basePaid);
        $advancedPaid = min($advancedBonus, $allowance - $basePaid - $periodicPaid);
        $bonusPaid = $periodicPaid + $advancedPaid;
        $minutes = $basePaid + $bonusPaid;
        // Un barème "bonus seulement" peut prévoir 0 minute par réussite
        // et un versement au N-ième succès : conserver alors une trace à 0.
        $bonusOnlyProgress = $minutes === 0 && $allowance > 0
            && $base === 0 && $bonus === 0 && $stars >= 4
            && $every > 0 && (int) $rules['bonus_minutes'] > 0;
        if ($minutes <= 0 && !$bonusOnlyProgress) {
            $reason = $walletCap > 0 && $balance >= $walletCap
                ? 'Plafond de cagnotte atteint'
                : 'Plafond de minutes gagnées atteint';
            return ['minutes' => 0, 'balance' => $balance, 'reason' => $reason];
        }

        $insert = $db->prepare(
            "INSERT INTO lp_screen_ledger
               (learner_id,kind,amount_minutes,attempt_id,template_slug,
                credit_day,stars,base_minutes,bonus_minutes,note)
             VALUES (:learner,'earn',:amount,:attempt,:slug,:day,:stars,:base,:bonus,:note)"
        );
        $insert->execute([
            'learner' => $learnerId, 'amount' => $minutes, 'attempt' => $attemptId,
            'slug' => $slug, 'day' => $day, 'stars' => $stars,
            'base' => $basePaid, 'bonus' => $bonusPaid,
            'note' => $advancedPaid > 0
                ? 'Bonus classe supérieure : +'.$gradeGap.' niveau(x), +'.$advancedPaid.' min'
                : null,
        ]);
        $db->prepare(
            'UPDATE lp_screen_wallet
             SET balance_minutes=balance_minutes+:amount,
                 earned_total=earned_total+:amount_total
             WHERE learner_id=:learner'
        )->execute([
            'learner' => $learnerId, 'amount' => $minutes, 'amount_total' => $minutes,
        ]);

        return ['minutes' => $minutes, 'balance' => $balance + $minutes, 'reason' => ''];
    }

    /** Le parent constate une utilisation, sans agir sur l'appareil lui-même. */
    public function spendForGuardian(
        int $guardianId, int $learnerId, int $minutes, string $note = '',
    ): int {
        $this->assertGuardian($guardianId, $learnerId);
        $this->assertReady();
        $maxSpend = $this->limitsReady() ? self::MAX_MINUTES : 240;
        if ($minutes < 1 || $minutes > $maxSpend) {
            throw new InvalidArgumentException('Nombre de minutes utilisées invalide.');
        }
        $note = trim($note);
        if (mb_strlen($note) > 140) {
            throw new InvalidArgumentException('Motif trop long (140 caractères maximum).');
        }

        $db = $this->database->connect();
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $this->lockLearner($db, $learnerId);
            $this->ensureWallet($db, $learnerId);
            $wallet = $db->prepare(
                'SELECT balance_minutes FROM lp_screen_wallet
                 WHERE learner_id=:learner FOR UPDATE'
            );
            $wallet->execute(['learner' => $learnerId]);
            $balance = (int) $wallet->fetchColumn();
            // Les transferts non acquittés réservent le solde sous le même verrou élève.
            $reserved = 0;
            if ((int) $db->query("SELECT COUNT(*) FROM lp_schema_migration WHERE version='005_screenguard_integration'")->fetchColumn() === 1) {
                $q = $db->prepare("SELECT minutes FROM lp_sg_transfer WHERE learner_id=? AND state IN ('pending','dispatched','uncertain') FOR UPDATE");
                $q->execute([$learnerId]);
                $reserved = array_sum($q->fetchAll(PDO::FETCH_COLUMN));
            }
            if ($balance - $reserved < $minutes) {
                throw new InvalidArgumentException('Solde de minutes insuffisant.');
            }
            $db->prepare(
                "INSERT INTO lp_screen_ledger
                 (learner_id,kind,amount_minutes,actor_account_id,note)
                 VALUES (:learner,'spend',:amount,:actor,:note)"
            )->execute([
                'learner' => $learnerId, 'amount' => -$minutes,
                'actor' => $guardianId, 'note' => $note !== '' ? $note : null,
            ]);
            $db->prepare(
                'UPDATE lp_screen_wallet
                 SET balance_minutes=balance_minutes-:minutes,
                     spent_total=spent_total+:spent
                 WHERE learner_id=:learner'
            )->execute([
                'minutes' => $minutes, 'spent' => $minutes, 'learner' => $learnerId,
            ]);
            if ($own) {
                $db->commit();
            }

            return $balance - $minutes;
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<string,int|bool> $rules
     * @return array<string,int|bool>
     */
    public static function validateSettings(array $rules): array
    {
        $expected = self::defaults();
        if (array_diff(array_keys($expected), array_keys($rules)) !== []) {
            throw new InvalidArgumentException('Barème incomplet.');
        }

        foreach ($expected as $key => $value) {
            $actual = $rules[$key];
            if (is_bool($value)) {
                if (!is_bool($actual)) {
                    throw new InvalidArgumentException('Option de barème invalide : '.$key);
                }
            } elseif (!is_int($actual)) {
                throw new InvalidArgumentException('Nombre invalide : '.$key);
            }
        }

        // Les limites ne sont pas pédagogiques : bornes techniques du stockage SQL.
        foreach ([
            'minutes_3','minutes_4','minutes_5','bonus_every','bonus_minutes',
            'daily_minutes_cap','daily_exercise_cap','balance_cap',
            'advanced_grade_bonus_minutes',
        ] as $name) {
            if ($rules[$name] < 0 || $rules[$name] > self::MAX_MINUTES) {
                throw new InvalidArgumentException('Nombre hors capacité technique : '.$name);
            }
        }
        if ($rules['minutes_3'] > $rules['minutes_4']
            || $rules['minutes_4'] > $rules['minutes_5']) {
            throw new InvalidArgumentException('Un meilleur résultat ne doit pas rapporter moins.');
        }
        return array_intersect_key($rules, $expected);
    }

    private function assertGuardian(int $guardianId, int $learnerId): void
    {
        if ($guardianId < 1 || $learnerId < 1
            || $this->learners->findForGuardian($guardianId, $learnerId) === null) {
            throw new InvalidArgumentException('Profil introuvable ou non autorisé.');
        }
    }

    private function assertReady(): void
    {
        if (!$this->isReady()) {
            throw new RuntimeException('Banque de minutes non activée : migration 003 absente.');
        }
    }

    private function lockLearner(PDO $db, int $learnerId): void
    {
        $lock = $db->prepare('SELECT id FROM lp_learner WHERE id=:learner FOR UPDATE');
        $lock->execute(['learner' => $learnerId]);
        if ($lock->fetchColumn() === false) {
            throw new InvalidArgumentException('Profil élève inexistant.');
        }
    }

    private function ensureWallet(PDO $db, int $learnerId): void
    {
        $db->prepare('INSERT IGNORE INTO lp_screen_wallet(learner_id) VALUES (:learner)')
            ->execute(['learner' => $learnerId]);
    }

    private static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Europe/Paris')))
            ->format('Y-m-d');
    }
}

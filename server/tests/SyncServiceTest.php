<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Calendar\SchoolCalendar;
use RelaisAsso\Sync\{Ids, SyncService};
use RelaisAsso\{Db, Migrator};

final class SyncServiceTest extends TestCase
{
    private PDO $pdo;
    private SyncService $sync;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        // act1 (Yoga) : 2 créneaux ; act2 (Théâtre) : 1 créneau.
        // u1 animateur d'act1, ur référent d'act1, uc correspondant d'act1, u2 animateur d'act2, ua administrateur, ux sans rôle.
        $this->pdo->exec("
          INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES
            ('u1','a@x.org','A','A',0,'2026-01-01'), ('u2','b@x.org','B','B',0,'2026-01-01'),
            ('ur','r@x.org','R','R',0,'2026-01-01'), ('uc','c@x.org','C','C',0,'2026-01-01'),
            ('ua','adm@x.org','Z','Z',1,'2026-01-01'), ('ux','x@x.org','X','X',0,'2026-01-01'),
            ('pl','l@x.org','Léa','Martin',0,'2026-01-01'), ('pt','t@x.org','Tom','Durand',0,'2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga'), ('act2','Théâtre');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES
            ('sl1','act1','n1','approved',2,'18:30','19:30'), ('sl1b','act1','n1','approved',4,'10:00','11:00'), ('sl2','act2','n1','approved',3,'17:00','18:00');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES
            ('act1','u1','animateur','n1'), ('act1','ur','referent','n1'), ('act1','uc','correspondant','n1'), ('act2','u2','animateur','n1');
          INSERT INTO enrollments (id,slot_id,person_id,left_at) VALUES
            ('m1','sl1','pl',NULL), ('m1b','sl1b','pl',NULL), ('mold','sl1','pt','2026-11-01'), ('m2','sl2','pt',NULL);
        ");
        $this->sync = new SyncService($this->pdo);
    }

    private function item(string $type, array $payload): array
    {
        return ['id' => bin2hex(random_bytes(4)), 'type' => $type, 'payload' => $payload];
    }

    private function user(string $id): array
    {
        return ['id' => $id];
    }

    private function rows(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    private function session(string $id = 's1'): array
    {
        return $this->item('session.upsert', ['id' => $id, 'slotId' => 'sl1', 'date' => '2026-12-17']);
    }

    private function mark(?bool $present, string $id = 'a1'): array
    {
        return $this->item('attendance.upsert', ['id' => $id, 'sessionId' => 's1', 'enrollmentId' => 'm1',
            'status' => $present === null ? null : ($present ? 'present' : 'absent')]);
    }

    /** @return array<string,?int> inscription => présence */
    private function marks(): array
    {
        return $this->pdo->query("SELECT enrollment_id, status = 'present' FROM attendances")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function testAdminWithoutActivityRoleCannotWrite(): void
    {
        $this->sync->push($this->user('u1'), [$this->session()]);
        $res = $this->sync->push($this->user('ua'), [$this->mark(true), $this->item('session.validate', ['id' => 's1'])]);
        $this->assertSame(0, $res['applied']);
        $this->assertSame([], $this->marks());

        $this->pdo->exec("INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','ua','animateur','n1')");
        $this->assertSame(1, $this->sync->push($this->user('ua'), [$this->mark(true)])['applied']);
    }

    public function testSecondIdForTheSameSessionIsRejected(): void
    {
        $this->sync->push($this->user('u1'), [$this->session('s1')]);
        $res = $this->sync->push($this->user('ur'), [$this->session('autre')]);
        $this->assertSame(0, $res['applied'], 'un identifiant ignoré ne doit pas être annoncé comme appliqué');
        $this->assertSame(1, $this->rows('sessions'));
    }

    public function testMarkCanReturnToNotFilledAndKeepsItsAuthor(): void
    {
        $u = $this->user('u1');
        $this->assertSame(3, $this->sync->push($u, [$this->session(), $this->mark(true), $this->mark(null)])['applied']);
        $this->assertSame(['m1' => null], $this->marks());
        $this->assertSame('u1', $this->pdo->query('SELECT updated_by FROM attendances')->fetchColumn());
        $this->assertNull($this->sync->pull($u)['attendances'][0]['status']);
    }

    public function testValidationMarksOnlyNotFilledAsAbsent(): void
    {
        $this->pdo->exec("
          INSERT INTO people (id,first_name,last_name,created_at) VALUES ('p3','C','C','2026-01-01'), ('p4','D','D','2026-01-01');
          INSERT INTO enrollments (id,slot_id,person_id) VALUES ('m3','sl1','p3'), ('m4','sl1','p4');
        ");
        $this->sync->push($this->user('u1'), [
            $this->session(),
            $this->mark(true),
            $this->item('attendance.upsert', ['id' => 'a3', 'sessionId' => 's1', 'enrollmentId' => 'm3', 'status' => null]),
        ]);
        $validate = $this->item('session.validate', ['id' => 's1']);
        $this->assertSame(1, $this->sync->push($this->user('ur'), [$validate])['applied']);

        // m1 reste présent ; m3 (remis à zéro) et m4 (jamais touché) deviennent absents ; mold est parti.
        $this->assertEquals(['m1' => 1, 'm3' => 0, 'm4' => 0], $this->marks());
        $session = $this->sync->pull($this->user('u1'))['sessions'][0];
        $this->assertNotNull($session['validatedAt']);

        $this->sync->push($this->user('u1'), [$validate]); // second appareil ou rejeu
        $this->assertSame('ur', $this->pdo->query('SELECT validated_by FROM sessions')->fetchColumn());
        $this->assertSame(3, $this->rows('attendances'));

        $this->sync->push($this->user('u1'), [$this->mark(null)]);
        $this->assertSame(0, $this->marks()['m1'], 'appel terminé : « non renseigné » vaut absent');
    }

    public function testValidationIsRefusedToCorrespondentAndForUnknownSession(): void
    {
        $this->sync->push($this->user('u1'), [$this->session()]);
        $this->assertSame(0, $this->sync->push($this->user('uc'), [$this->item('session.validate', ['id' => 's1'])])['applied']);
        $this->assertSame(0, $this->sync->push($this->user('u1'), [$this->item('session.validate', ['id' => 'inconnue'])])['applied']);
    }

    public function testFilledAbsencesUseTheSharedDeterministicId(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->item('session.validate', ['id' => 's1'])]);
        $this->assertSame(Ids::attendance('s1', 'm1'), $this->pdo->query('SELECT id FROM attendances')->fetchColumn());
        // Même valeur que le test de app/src/sync/ids.test.ts.
        $this->assertSame('a9675290-323c-53d0-b880-d6511996b030', Ids::attendance('s1', 'm1'));
    }

    public function testPullReturnsOnlyOwnActivities(): void
    {
        $data = $this->sync->pull($this->user('u1'));
        $this->assertSame(['Yoga'], array_column($data['activities'], 'name'));
        $slot = array_column($data['slots'], null, 'id')['sl1'];
        $this->assertSame(['startTime' => '18:30', 'endTime' => '19:30', 'weekday' => 2], ['startTime' => $slot['startTime'], 'endTime' => $slot['endTime'], 'weekday' => $slot['weekday']]);
        $this->assertEqualsCanonicalizing(['sl1', 'sl1b'], array_column($data['slots'], 'id'));
        $this->assertNotContains('m2', array_column($data['enrollments'], 'id'));
    }

    public function testPullGivesContactsOnlyForOwnActivities(): void
    {
        $team = $this->sync->pull($this->user('u1'))['team'];
        $this->assertEqualsCanonicalizing(['act1:u1:animateur', 'act1:ur:referent', 'act1:uc:correspondant'], array_column($team, 'id'));
        $this->assertSame(['id', 'activityId', 'personId', 'firstName', 'lastName', 'email', 'phone', 'role'], array_keys($team[0]));
        $this->pdo->exec("UPDATE people SET phone = '06 39 98 00 01'");
        $data = $this->sync->pull($this->user('u1'));
        $this->assertSame('06 39 98 00 01', $data['enrollments'][0]['phone']);
        $this->assertArrayHasKey('email', $data['enrollments'][0]);
        $other = $this->sync->pull($this->user('ux'));
        $this->assertSame([], $other['team']);
        $this->assertSame([], $other['enrollments']);
    }

    public function testPullGivesTheFamilyContactOfAnEnrolledPerson(): void
    {
        // Marie a inscrit Léa sans être inscrite elle-même.
        $this->pdo->exec("INSERT INTO people (id,email,first_name,last_name,phone,created_at)
                          VALUES ('pm','famille@x.org','Marie','Martin','06 39 98 00 02','2026-01-01');
                          UPDATE people SET email = NULL, contact_id = 'pm' WHERE id = 'pl'");
        $byId = array_column($this->sync->pull($this->user('u1'))['enrollments'], null, 'id');
        $this->assertSame(['firstName' => 'Marie', 'lastName' => 'Martin', 'email' => 'famille@x.org', 'phone' => '06 39 98 00 02'], $byId['m1']['contact']);
        $this->assertNull($byId['mold']['contact']);
    }

    public function testOnlyApprovedSlotsOfTheActiveSeasonAreUsed(): void
    {
        $this->pdo->exec("UPDATE slots SET status = 'proposed' WHERE id = 'sl1'");
        $this->assertSame(['sl1b'], array_column($this->sync->pull($this->user('u1'))['slots'], 'id'));
        $this->assertSame(0, $this->sync->push($this->user('u1'), [$this->session()])['applied']);

        // Saison close : les rôles de cette saison ne donnent plus rien à voir.
        $this->pdo->exec("UPDATE seasons SET status = 'closed'");
        $this->assertSame([], $this->sync->pull($this->user('u1'))['activities']);
    }

    public function testCancelledSessionCannotBeMarkedOrValidated(): void
    {
        $this->sync->push($this->user('u1'), [$this->session()]);
        $this->pdo->exec("UPDATE sessions SET cancelled_at = 't'");
        $res = $this->sync->push($this->user('u1'), [$this->mark(true), $this->item('session.validate', ['id' => 's1'])]);
        $this->assertSame(0, $res['applied']);
        $this->assertSame([], $this->marks());
    }

    public function testHolidaySettingsDefaultToClosedAndSlotsInherit(): void
    {
        $this->pdo->exec("UPDATE slots SET runs_school_holidays = 1 WHERE id = 'sl1'");
        $data = $this->sync->pull($this->user('u1'));
        $this->assertFalse($data['activities'][0]['runsSchoolHolidays']);
        $this->assertFalse($data['activities'][0]['runsPublicHolidays']);
        $slots = array_column($data['slots'], null, 'id');
        $this->assertTrue($slots['sl1']['runsSchoolHolidays']);
        $this->assertNull($slots['sl1b']['runsSchoolHolidays']);
    }

    public function testSchoolZoneIsCByDefaultAndCanBeChanged(): void
    {
        $calendar = $this->sync->pull($this->user('u1'))['calendar'];
        $this->assertSame('C', $calendar['zone']);
        $this->assertContains(['name' => 'Vacances de Noël', 'start' => '2026-12-20', 'end' => '2027-01-03'], $calendar['holidays']);

        (new SchoolCalendar($this->pdo))->setZone('a');
        $this->assertSame('A', $this->sync->pull($this->user('u1'))['calendar']['zone']);
        $this->expectException(\InvalidArgumentException::class);
        (new SchoolCalendar($this->pdo))->setZone('D');
    }

    public function testPullKeepsFormerEnrolmentsWithLeftAt(): void
    {
        $members = array_column($this->sync->pull($this->user('u1'))['enrollments'], null, 'id');
        $this->assertArrayHasKey('mold', $members, 'une inscription terminée reste visible pour les anciennes sessions');
        $this->assertSame('2026-11-01', $members['mold']['leftAt']);
        $this->assertNull($members['m1']['leftAt']);
        $this->assertSame('sl1', $members['m1']['slotId']);
    }

    public function testAdminSeesEverythingAndPersonWithoutRoleSeesNothing(): void
    {
        $this->assertCount(2, $this->sync->pull($this->user('ua'))['activities']);
        $none = $this->sync->pull($this->user('ux'));
        $this->assertSame([], $none['activities']);
        $this->assertSame([], $none['enrollments']);
    }

    public function testPushIsIdempotentAndUpdatesAttendance(): void
    {
        $u = $this->user('u1');
        $batch = [
            $this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17']),
            $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'status' => 'present']),
        ];
        $this->assertSame(2, $this->sync->push($u, $batch)['applied']);
        $this->sync->push($u, $batch); // rejeu après coupure réseau
        $this->assertSame(1, $this->rows('attendances'));

        $this->sync->push($u, [$this->item('attendance.upsert', ['id' => 'a2', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'status' => 'absent'])]);
        $this->assertSame(0, (int) $this->pdo->query("SELECT status = 'present' FROM attendances")->fetchColumn());
    }

    public function testPushRejectsOtherActivities(): void
    {
        $res = $this->sync->push($this->user('u1'), [
            $this->item('session.upsert', ['id' => 's9', 'slotId' => 'sl2', 'date' => '2026-12-17']),
        ]);
        $this->assertSame(0, $res['applied']);
        $this->assertCount(1, $res['rejected']);
    }

    public function testReferentWritesButCorrespondentIsReadOnly(): void
    {
        $session = $this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17']);
        $this->assertSame(0, $this->sync->push($this->user('uc'), [$session])['applied'], 'le correspondant ne crée pas de session');

        $this->assertSame(1, $this->sync->push($this->user('ur'), [$session])['applied'], 'le référent crée la session');
        $attendance = $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'status' => 'present']);
        $this->assertSame(0, $this->sync->push($this->user('uc'), [$attendance])['applied'], 'le correspondant ne pointe pas');
        $this->assertSame(1, $this->sync->push($this->user('ur'), [$attendance])['applied']);

        $read = $this->sync->pull($this->user('uc'));
        $this->assertCount(1, $read['attendances'], 'le correspondant lit les présences de son activité');
    }

    public function testSessionNeedsAnExistingSlotAndAValidDate(): void
    {
        $u = $this->user('u1');
        foreach ([
            ['id' => 's1', 'activityId' => 'act1', 'date' => '2026-12-17'],   // le créneau est obligatoire
            ['id' => 's2', 'slotId' => 'inconnu', 'date' => '2026-12-17'],
            ['id' => 's3', 'slotId' => 'sl1', 'date' => '17/12/2026'],
        ] as $payload) {
            $this->assertSame(0, $this->sync->push($u, [$this->item('session.upsert', $payload)])['applied']);
        }
        $this->assertSame(0, $this->rows('sessions'));
    }

    public function testAttendanceMustUseAnEnrolmentOfTheSessionSlot(): void
    {
        $u = $this->user('u1');
        $this->sync->push($u, [$this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17'])]);
        // m1b est inscrite au créneau sl1b de la même activité, pas à sl1.
        $res = $this->sync->push($u, [$this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1b', 'status' => 'present'])]);
        $this->assertSame(0, $res['applied']);
        $this->assertSame(0, $this->rows('attendances'));
    }

    private function cancelled(): array
    {
        return $this->sync->pull($this->user('u1'))['sessions'][0];
    }

    public function testCancelThenRestoreKeepsMarks(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->mark(true)]);
        $res = $this->sync->push($this->user('ur'), [$this->item('session.cancel', ['id' => 's1', 'reason' => ' Salle fermée '])]);
        $this->assertSame(1, $res['applied']);
        $this->assertNotNull($this->cancelled()['cancelledAt']);
        $this->assertSame('Salle fermée', $this->cancelled()['cancelReason']);

        // Annulée : aucun pointage ni validation.
        $late = $this->sync->push($this->user('u1'), [$this->mark(false), $this->item('session.validate', ['id' => 's1'])]);
        $this->assertSame(0, $late['applied']);
        $this->assertSame(['m1' => 1], $this->marks());

        $this->assertSame(1, $this->sync->push($this->user('u1'), [$this->item('session.restore', ['id' => 's1'])])['applied']);
        $this->assertNull($this->cancelled()['cancelledAt']);
        $this->assertSame('', $this->cancelled()['cancelReason']);
        $this->assertSame(['m1' => 1], $this->marks());
    }

    public function testOnlyAnimatorsAndReferentsCancel(): void
    {
        $this->sync->push($this->user('u1'), [$this->session()]);
        foreach (['uc', 'ua', 'u2', 'ux'] as $user) {
            $res = $this->sync->push($this->user($user), [$this->item('session.cancel', ['id' => 's1'])]);
            $this->assertSame(0, $res['applied'], $user);
        }
        $this->assertNull($this->cancelled()['cancelledAt']);
        $long = $this->item('session.cancel', ['id' => 's1', 'reason' => str_repeat('é', 201)]);
        $this->assertSame(0, $this->sync->push($this->user('u1'), [$long, $this->item('session.cancel', ['id' => 'inconnue'])])['applied']);
    }

    private function weekly(): void
    {
        $this->pdo->exec("INSERT INTO activities (id,name,recurrence) VALUES ('actw','Guitare','weekly');
            INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('actw','u1','animateur','n1');
            INSERT INTO slots (id,activity_id,season_id,status) VALUES ('slw','actw','n1','approved');
            INSERT INTO enrollments (id,slot_id,person_id) VALUES ('w1','slw','pl'), ('w2','slw','pt')");
    }

    private function lesson(string $enrollment, ?string $status, ?string $madeUpOn = null): array
    {
        return $this->item('attendance.upsert', ['id' => "a$enrollment", 'sessionId' => 'w', 'enrollmentId' => $enrollment,
            'status' => $status, 'madeUpOn' => $madeUpOn]);
    }

    public function testWeeklySheetIsDatedOnMondayAndKeepsNoClassAtValidation(): void
    {
        $this->weekly();
        $wrong = $this->item('session.upsert', ['id' => 'w', 'slotId' => 'slw', 'date' => '2026-12-15']);
        $this->assertSame(0, $this->sync->push($this->user('u1'), [$wrong])['applied']);
        $res = $this->sync->push($this->user('u1'), [
            $this->item('session.upsert', ['id' => 'w', 'slotId' => 'slw', 'date' => '2026-12-14']),
            $this->lesson('w1', 'cancelled', '2026-12-19'),
            $this->item('session.validate', ['id' => 'w']),
        ]);
        $this->assertSame(3, $res['applied']);
        $this->assertSame(['w1' => 'cancelled', 'w2' => 'absent'],
            $this->pdo->query('SELECT enrollment_id, status FROM attendances')->fetchAll(PDO::FETCH_KEY_PAIR));
        $data = $this->sync->pull($this->user('u1'));
        $this->assertSame('weekly', array_column($data['activities'], null, 'id')['actw']['recurrence']);
        $this->assertNull(array_column($data['slots'], null, 'id')['slw']['weekday']);
        $marks = array_column($this->sync->pull($this->user('u1'))['attendances'], null, 'enrollmentId');
        $this->assertSame('2026-12-19', $marks['w1']['madeUpOn']);

        // Pas d'annulation de la semaine entière, ni de date de rattrapage sur autre chose qu'un cours annulé.
        $this->assertSame(0, $this->sync->push($this->user('u1'), [
            $this->item('session.cancel', ['id' => 'w']), $this->lesson('w2', 'absent', '2026-12-19'),
        ])['applied']);
    }

    public function testFixedSlotRefusesLessonStates(): void
    {
        $this->sync->push($this->user('u1'), [$this->session()]);
        foreach (['no_class', 'cancelled', 'n importe quoi'] as $status) {
            $item = $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'status' => $status]);
            $this->assertSame(0, $this->sync->push($this->user('u1'), [$item])['applied'], $status);
        }
    }

    public function testMakeUpSessionSettlesACancellation(): void
    {
        $makeUp = fn(string $id, string $date) => $this->item('session.upsert',
            ['id' => $id, 'slotId' => 'sl1', 'date' => $date, 'makesUpSessionId' => 's1']);
        $push = fn(array $item): int => $this->sync->push($this->user('u1'), [$item])['applied'];
        $push($this->session());

        $this->assertSame(0, $push($makeUp('r1', '2026-12-19')), 'séance non annulée');
        $push($this->item('session.cancel', ['id' => 's1', 'toMakeUp' => true]));
        $this->assertSame(1, $push($makeUp('r1', '2026-12-19')));
        $this->assertSame(1, $push($makeUp('r1', '2026-12-19')), 'rejeu');
        $this->assertSame(0, $push($makeUp('r2', '2026-12-20')), 'déjà rattrapée');
        $this->assertSame(0, $push($this->item('session.restore', ['id' => 's1'])), 'déjà rattrapée');

        // Le rattrapage annulé à son tour : la séance redevient due.
        $push($this->item('session.cancel', ['id' => 'r1']));
        $this->assertSame(1, $push($makeUp('r2', '2026-12-20')));
        $sessions = array_column($this->sync->pull($this->user('u1'))['sessions'], null, 'id');
        $this->assertTrue($sessions['s1']['toMakeUp']);
        $this->assertNull($sessions['r1']['makesUpSessionId']);
        $this->assertSame('s1', $sessions['r2']['makesUpSessionId']);
    }

    /** @return list<array{?string,?string,string}> ancienne valeur, nouvelle, auteur */
    private function guest(array $override = []): array
    {
        return $this->item('guest.upsert', $override + ['id' => 'g1', 'sessionId' => 's1',
            'firstName' => ' Zoé ', 'lastName' => 'Blanc', 'comment' => 'Vient tester']);
    }

    public function testGuestIsKeptOutOfPeopleAndReadByCorrespondent(): void
    {
        $people = $this->rows('people');
        $res = $this->sync->push($this->user('ur'), [$this->session(), $this->guest(), $this->guest()]);
        $this->assertSame(3, $res['applied'], 'un rejeu est accepté');
        $this->assertSame(1, $this->rows('guest_attendances'));
        $this->assertSame($people, $this->rows('people'));
        $this->assertSame(
            [['id' => 'g1', 'sessionId' => 's1', 'firstName' => 'Zoé', 'lastName' => 'Blanc', 'comment' => 'Vient tester']],
            $this->sync->pull($this->user('uc'))['guests'],
        );
        $this->assertSame([], $this->sync->pull($this->user('u2'))['guests']);
    }

    public function testOnlyTheTeamAddsOrRemovesGuests(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->guest()]);
        foreach (['uc', 'u2', 'ua', 'ux'] as $who) {
            $res = $this->sync->push($this->user($who), [$this->guest(['id' => 'g2']), $this->item('guest.delete', ['id' => 'g1'])]);
            $this->assertSame(0, $res['applied'], $who);
        }
        $this->assertSame(1, $this->rows('guest_attendances'));
        $delete = $this->item('guest.delete', ['id' => 'g1']);
        $this->assertSame(2, $this->sync->push($this->user('u1'), [$delete, $delete])['applied']);
        $this->assertSame(0, $this->rows('guest_attendances'));
    }

    public function testGuestNeedsAFullNameAndAHeldSession(): void
    {
        $u = $this->user('u1');
        $this->sync->push($u, [$this->session()]);
        $bad = [['firstName' => '  '], ['lastName' => null], ['comment' => str_repeat('a', 201)], ['sessionId' => 'inconnue']];
        $this->assertSame(0, $this->sync->push($u, array_map($this->guest(...), $bad))['applied']);
        $this->sync->push($u, [$this->item('session.cancel', ['id' => 's1'])]);
        $this->assertSame(0, $this->sync->push($u, [$this->guest()])['applied']);
    }

    public function testCorrespondentReadsTheirActivityButWritesNothing(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->mark(true)]);
        $res = $this->sync->push($this->user('uc'), [
            $this->session(), $this->mark(false), $this->item('session.validate', ['id' => 's1']),
            $this->item('session.cancel', ['id' => 's1']), $this->item('session.restore', ['id' => 's1']),
        ]);
        $this->assertSame(0, $res['applied']);
        $this->assertSame(['m1' => 1], $this->marks());
        $pull = $this->sync->pull($this->user('uc'));
        $this->assertSame(['act1'], array_column($pull['activities'], 'id'));
        $this->assertSame(['s1'], array_column($pull['sessions'], 'id'));
    }

    private function seen(?string $previous, string $status): array
    {
        return $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1',
            'status' => $status, 'previous' => $previous]);
    }

    public function testReplacingAnUnseenMarkOfSomeoneElseIsReported(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->seen(null, 'present')]);
        // Le référent, hors ligne, n'avait pas vu la marque.
        $res = $this->sync->push($this->user('ur'), [$this->session(), $this->seen(null, 'absent')]);
        $this->assertSame([['sessionId' => 's1', 'enrollmentId' => 'm1', 'by' => 'A A']], $res['conflicts']);
        $this->assertSame(['m1' => 0], $this->marks(), 'le dernier envoi l’emporte');
    }

    public function testKnownCorrectionsAndSameValuesAreNotConflicts(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->seen(null, 'present')]);
        $this->assertSame([], $this->sync->push($this->user('ur'), [$this->seen(null, 'present')])['conflicts'], 'même valeur');
        $this->assertSame([], $this->sync->push($this->user('u1'), [$this->seen('present', 'absent')])['conflicts'], 'vue puis corrigée');
        $own = [$this->seen(null, 'present'), $this->seen(null, 'absent')];
        $this->assertSame([], $this->sync->push($this->user('u1'), $own)['conflicts'], 'ses propres marques');
    }

    private function history(): array
    {
        return $this->pdo->query('SELECT old_status, new_status, changed_by FROM attendance_history ORDER BY id')
            ->fetchAll(PDO::FETCH_NUM);
    }

    public function testCorrectionsKeepTheReplacedValueAndItsAuthor(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->mark(true)]);
        $this->sync->push($this->user('u1'), [$this->item('session.validate', ['id' => 's1'])]);
        $this->assertSame([], $this->history(), 'la première saisie et la validation ne sont pas des corrections');

        $this->sync->push($this->user('ur'), [$this->mark(false)]);
        $this->sync->push($this->user('ur'), [$this->mark(false)]);
        $this->assertSame([['present', 'absent', 'ur']], $this->history(), 'un envoi rejoué n’ajoute rien');
    }

    public function testOverwrittenMarksAreTracedBeforeValidationToo(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->mark(true)]);
        $this->sync->push($this->user('ur'), [$this->mark(null)]);
        $this->assertSame([['present', null, 'ur']], $this->history());
    }

    public function testMarkAddedAfterValidationIsTraced(): void
    {
        $this->sync->push($this->user('u1'), [$this->session(), $this->item('session.validate', ['id' => 's1'])]);
        $this->pdo->exec("INSERT INTO enrollments (id,slot_id,person_id) VALUES ('mnew','sl1','ux')");
        $this->sync->push($this->user('u1'), [$this->item('attendance.upsert',
            ['id' => 'anew', 'sessionId' => 's1', 'enrollmentId' => 'mnew', 'status' => 'present'])]);
        $this->assertSame([[null, 'present', 'u1']], $this->history());
    }
}

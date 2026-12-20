<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Attendance\OfflinePressRules as R;
use WorkforceOne\Settings\OfflineMode;
use WorkforceOne\Support\EcdsaVerify;

/** Offline mode (3.31.183, docs/tasks/offline-mode.md): settings, the press time, the decision, the phone's signature. */
final class OfflineModeTest extends TestCase
{
    private const SPKI = 'MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEXHT7VzB2tr80Q0oGgVpxxfLWKAG1vLh+cLGOqvps8+5/3QBOE8RuWQJowAGwLQCPbGzm++xjfF+Z8G+uvfC0gA==';
    private const DATA = 'hello|press';
    private const SIG = 'J7fTTgNO1hndGSBm4KlUFGV1N35Vz7oAjqvzt5XkZ93NGDoR3cafFuGIKnj1qn1OPJNiA2jx+EpFfiyCToqSsQ==';

    public function testSettings(): void
    {
        $this->assertSame(['enabled' => 0, 'max_delay_hours' => 12, 'monthly_cap' => 8], OfflineMode::config(null));
        $this->assertSame(['enabled' => 1, 'max_delay_hours' => 24, 'monthly_cap' => 0], OfflineMode::config(['enabled' => 1, 'max_delay_hours' => '24', 'monthly_cap' => 0]));
        $this->assertSame(12, OfflineMode::config(['max_delay_hours' => 73])['max_delay_hours'], 'out of bounds: the default');
        $this->assertSame(['enabled' => 1, 'max_delay_hours' => 6, 'monthly_cap' => 3], OfflineMode::fromPost(['offline_mode_enabled' => '1', 'offline_mode_delay' => '6', 'offline_mode_cap' => '3'], []));
        $this->assertSame('offline_mode_numbers', OfflineMode::fromPost(['offline_mode_delay' => '0'], []));
        $this->assertSame('offline_mode_numbers', OfflineMode::fromPost(['offline_mode_cap' => '2.5'], []));
        $this->assertSame(['enabled' => 0, 'max_delay_hours' => 5, 'monthly_cap' => 8], OfflineMode::fromPost(['offline_mode_delay' => ''], ['max_delay_hours' => 5]), 'empty keeps the saved value');
        $this->assertNotContains('pay', OfflineMode::PAGES);
        $this->assertContains('dashboard', OfflineMode::PAGES);
    }

    public function testSignature(): void
    {
        $this->assertTrue(EcdsaVerify::verify(self::DATA, self::SIG, self::SPKI), 'a WebCrypto P-256 signature');
        $this->assertFalse(EcdsaVerify::verify(self::DATA . 'x', self::SIG, self::SPKI), 'other data');
        $this->assertFalse(EcdsaVerify::verify(self::DATA, 'AAAA', self::SPKI), 'not a signature');
        $this->assertFalse(EcdsaVerify::verify(self::DATA, self::SIG, 'bm90IGEga2V5'), 'not a key');
        $this->assertSame('', EcdsaVerify::rawToDer(str_repeat("\x01", 63)));
        $der = EcdsaVerify::rawToDer(str_repeat("\xff", 64));
        $this->assertSame("\x30", $der[0]);
        $this->assertSame(33, ord($der[3]), 'a high bit gets a leading zero');
    }

    /** An anchor at 08:00:00, the press 55 min later, received at 10:12. */
    private function p(array $over = []): array
    {
        $a = 1796000000000;
        return $over + ['anchor_server_ms' => $a, 'anchor_phone_ms' => $a + 30000, 'anchor_doc' => 'd1', 'press_doc' => 'd1', 'mono_ms' => 3300000,
            'wall_ms' => 3300500, 'phone_press_ms' => $a + 30000 + 3300500, 'phone_upload_ms' => $a + 8000000 + 30000];
    }

    public function testTimeProven(): void
    {
        $a = 1796000000000;
        $t = R::time($this->p(), $a + 8000000, 12 * 3600, 0, 'sign_in', 7200);
        $this->assertTrue($t['sure']);
        $this->assertSame([], $t['reasons']);
        $this->assertSame($a + 3300500, $t['ms'], 'Sign In: the later of the two clocks');
        $this->assertSame($a + 3300000, R::time($this->p(), $a + 8000000, 43200, 0, 'sign_out', 7200)['ms'], 'Sign Out: the earlier');
    }

    public function testTimeNotProven(): void
    {
        $a = 1796000000000;
        $moved = R::time($this->p(['wall_ms' => 3300000 + 200000]), $a + 8000000, 43200, 0, 'sign_in', 7200);
        $this->assertFalse($moved['sure']);
        $this->assertContains('clock_changed', $moved['reasons'], 'the phone clock moved 200 s against the elapsed time');
        $this->assertTrue(R::time($this->p(['wall_ms' => 3300000 + 89000]), $a + 8000000, 43200, 0, 'sign_in', 7200)['sure'], '89 s: within the drift');
        $skew = R::time($this->p(['phone_upload_ms' => $a + 8000000 + 30000 + 200000]), $a + 8000000, 43200, 0, 'sign_in', 7200);
        $this->assertContains('clock_changed', $skew['reasons'], 'the clock moved and back');
        $rcv = $a + 3300500 + 12 * 3600000 + 1000;
        $late = R::time($this->p(['phone_upload_ms' => $rcv + 30000]), $rcv, 43200, 0, 'sign_in', 7200);
        $this->assertContains('late', $late['reasons']);
        $this->assertTrue($late['sure'], 'late is not unproven');
        $stale = R::time($this->p(['mono_ms' => 3 * 3600000, 'wall_ms' => 3 * 3600000, 'phone_press_ms' => $a + 30000 + 3 * 3600000]), $a + 4 * 3600000, 43200, 0, 'sign_in', 7200);
        $this->assertContains('stale_contact', $stale['reasons'], '3 h after the last contact (owner Q2: 2 h)');
        $fresh = R::time($this->p(['mono_ms' => 3 * 3600000, 'wall_ms' => 3 * 3600000, 'phone_press_ms' => $a + 30000 + 3 * 3600000]), $a + 4 * 3600000, 43200, $a + 2 * 3600000, 'sign_in', 7200);
        $this->assertNotContains('stale_contact', $fresh['reasons'], 'a contact 1 h before the press');
        $online = R::time($this->p(), $a + 8000000, 43200, $a + 4000000, 'sign_in', 7200);
        $this->assertContains('was_online', $online['reasons'], 'it talked to the server after the press');
        $this->assertNotContains('was_online', R::time($this->p(), $a + 8000000, 43200, $a + 7900000, 'sign_in', 7200)['reasons'], 'just before this upload');
        // Review 3.31.183 #4: the upload's own contact must not hide an earlier one after the press.
        $this->assertContains('was_online', R::time($this->p(), $a + 8000000, 43200, [$a + 4000000, $a + 7900000], 'sign_in', 7200)['reasons'], 'every contact counts');
        $this->assertNotContains('was_online', R::time($this->p(), $a + 8000000, 43200, [$a + 1000000, $a + 7900000], 'sign_in', 7200)['reasons'], 'contacts before the press and just before the upload');
        $this->assertNotContains('stale_contact', R::time($this->p(['mono_ms' => 3 * 3600000, 'wall_ms' => 3 * 3600000, 'phone_press_ms' => $a + 30000 + 3 * 3600000]), $a + 4 * 3600000, 43200, [$a + 2 * 3600000, $a + 4 * 3600000 - 1000], 'sign_in', 7200)['reasons'], 'the last contact before the press, from the list');
    }

    public function testRestart(): void
    {
        $a = 1796000000000;
        $r = R::time($this->p(['press_doc' => 'd2']), $a + 8000000, 43200, 0, 'sign_in', 7200);
        $this->assertFalse($r['sure'], 'owner (review): after a restart the manager decides, even when the clock agreed');
        $this->assertContains('restarted', $r['reasons']);
        $this->assertSame($a + 3300500, $r['ms'], 'the phone clock less its offset at the anchor');
        $bad = R::time($this->p(['press_doc' => 'd2', 'phone_upload_ms' => $a + 8000000 + 600000]), $a + 8000000, 43200, 0, 'sign_in', 7200);
        $this->assertContains('restarted', $bad['reasons']);
        $this->assertFalse($bad['sure']);
        $future = R::time($this->p(['press_doc' => 'd2', 'phone_press_ms' => $a + 9999999999]), $a + 8000000, 43200, 0, 'sign_in', 7200);
        $this->assertContains('time_unproven', $future['reasons']);
        $this->assertSame($a + 8000000, $future['ms'], 'never after it arrived');
    }

    public function testLocation(): void
    {
        $at = 1796003300000;
        $this->assertSame([true, ''], R::locationSound('sign_in', false, true, null, null, null, null, $at, '', ''), 'a day without a location');
        $this->assertSame([false, 'no_location'], R::locationSound('sign_in', true, true, null, null, null, null, $at, '', ''));
        $this->assertSame([true, ''], R::locationSound('sign_in', true, true, 30.0, 31.0, 100.0, $at - 120000, $at, 'verified', 'inside'));
        $this->assertSame([false, 'accuracy'], R::locationSound('sign_in', true, true, 30.0, 31.0, 101.0, $at, $at, 'verified', 'inside'));
        $this->assertSame([false, 'fix_age'], R::locationSound('sign_in', true, true, 30.0, 31.0, 20.0, $at - 121000, $at, 'verified', 'inside'));
        $this->assertSame([false, 'outside'], R::locationSound('sign_in', true, true, 30.0, 31.0, 20.0, $at, $at, 'verified', 'outside'));
        $this->assertSame([true, ''], R::locationSound('sign_out', true, true, 30.0, 31.0, 20.0, $at, $at, 'verified', 'outside'), 'owner Q5: Sign Out as online');
        $this->assertSame([true, ''], R::locationSound('sign_out', true, true, 30.0, 31.0, 900.0, $at - 600000, $at, 'suspicious', 'outside'), 'owner Q5: any position, as online');
        $this->assertSame([false, 'no_location'], R::locationSound('sign_out', true, true, null, null, null, null, $at, '', ''), '...but a position');
        $this->assertSame([false, 'integrity'], R::locationSound('sign_in', true, true, 30.0, 31.0, 20.0, $at, $at, 'suspicious', 'inside'));
    }

    public function testDecide(): void
    {
        $ok = ['rule' => '', 'time_sure' => true, 'time_reasons' => [], 'location_ok' => true, 'location_reason' => '', 'face' => 'matched',
            'auto_count' => 7, 'cap' => 8, 'month_closed' => false, 'pending_correction' => false];
        $this->assertSame(['decision' => 'auto', 'reason' => ''], R::decide($ok));
        $this->assertSame('cap', R::decide(['auto_count' => 8] + $ok)['reason']);
        $this->assertSame('manager', R::decide(['cap' => 0, 'auto_count' => 0] + $ok)['decision'], 'cap 0: never automatic');
        $this->assertSame(['decision' => 'refused', 'reason' => 'not_working_day'], R::decide(['rule' => 'not_working_day'] + $ok));
        $this->assertSame(['decision' => 'refused', 'reason' => 'too_late'], R::decide(['rule' => 'too_late'] + $ok));
        $this->assertSame('manager', R::decide(['rule' => 'too_late', 'time_sure' => false, 'time_reasons' => ['clock_changed']] + $ok)['decision'], 'too late but the time is not proven');
        $this->assertSame(['decision' => 'waiting', 'reason' => 'not_signed_in'], R::decide(['rule' => 'not_signed_in'] + $ok));
        $this->assertSame('manager', R::decide(['rule' => 'already_signed_in'] + $ok)['decision']);
        $this->assertSame('late', R::decide(['time_reasons' => ['late']] + $ok)['reason']);
        $this->assertSame('accuracy', R::decide(['location_ok' => false, 'location_reason' => 'accuracy'] + $ok)['reason']);
        $this->assertSame('face_missing', R::decide(['face' => 'missing'] + $ok)['reason']);
        $this->assertSame('month_closed', R::decide(['month_closed' => true] + $ok)['reason']);
        $this->assertSame('pending_correction', R::decide(['pending_correction' => true] + $ok)['reason']);
        $this->assertSame([['time', true], ['location', false], ['face', true], ['delay', false], ['contact', true]],
            R::checks(['time_reasons' => ['late'], 'location_ok' => false, 'face' => 'not_required']));
        $this->assertSame(['2026-02-01', '2026-02-28'], R::month('2026-02-14'));
    }
}

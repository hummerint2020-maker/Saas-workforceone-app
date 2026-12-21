<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Licensing\Base64Url;
use WorkforceOne\Licensing\Config;
use WorkforceOne\Licensing\SubscriptionView;

/** Licensing, phase 4: what the Subscription page shows (mockup docs/mockups/subscription/). */
final class LicensingViewTest extends TestCase
{
    private const NOW = 1798761600;

    private static function config(array $over = []): Config
    {
        return Config::fromValues(array_merge(['url' => 'https://hq.example.com', 'key' => Base64Url::encode(str_repeat("\x01", 32)), 'home' => 'https://acme.example.com',
            'sodium' => true, 'trusted' => ['test1' => Base64Url::encode(str_repeat("\x02", 32))]], $over));
    }

    private static function state(array $over = []): array
    {
        return array_merge(['v' => 1, 'attempt_at' => self::NOW - 600, 'trigger' => 'cron', 'result' => 'ok', 'reason' => '', 'http' => 200, 'hq_code' => '', 'failures' => 0,
            'skew' => 4, 'sent' => ['employees' => 27, 'daily_workers' => 4, 'plugin_version' => '3.31.197'], 'ok_at' => self::NOW - 600,
            'payload' => ['mode' => 'full', 'status' => 'trial', 'next_mode' => 'limited', 'next_at' => self::NOW + 86400, 'plan' => 'basic', 'plan_version' => 1,
                'limits' => ['max_employees' => 25, 'max_daily_workers' => 10], 'features' => ['breaks' => true, 'whatsapp' => false, 'ai_reports' => true],
                'period_end' => null, 'sub' => 'acme', 'iat' => self::NOW - 600, 'exp' => self::NOW + 6 * 86400]], $over);
    }

    public function testTheOkScreen(): void
    {
        $v = SubscriptionView::build(self::state(), self::config(), 27, 4, ['breaks' => true, 'whatsapp' => true, 'ai_reports' => true], self::NOW);
        $this->assertSame(['ok', 'full', 'limited', false], [$v['tone'], $v['licence']['mode'], $v['licence']['next_mode'], $v['licence']['expired']]);
        $this->assertSame([['key' => 'max_employees', 'limit' => 25, 'now' => 27, 'over' => true], ['key' => 'max_daily_workers', 'limit' => 10, 'now' => 4, 'over' => false]], $v['limits']);
        $this->assertSame([['name' => 'whatsapp', 'plan' => false, 'site' => true]], $v['features'], 'only the features that differ are listed');
        $this->assertSame(2, $v['features_matching']);
        $this->assertNull($v['skew'], 'a few seconds of difference is no warning');
        $this->assertTrue($v['can_ask']);
        $this->assertSame(['hq.example.com/wp-json/wfo-hq/v1/license/check', 'AQEBAQEB', 'constant', ['test1']], [$v['hq'], $v['key_prefix'], $v['key_source'], $v['kids']]);
    }

    public function testTonesAndWarnings(): void
    {
        foreach (['unverified' => 'warn', 'unauthorized' => 'bad', 'site_mismatch' => 'bad', 'network' => 'down', 'rate_limited' => 'down', 'nonsense' => 'idle'] as $result => $tone) {
            $this->assertSame($tone, SubscriptionView::build(self::state(['result' => $result]), self::config(), 1, 1, [], self::NOW)['tone'], $result);
        }
        $this->assertSame('idle', SubscriptionView::build([], self::config(), 1, 1, [], self::NOW)['tone'], 'never checked');
        $this->assertNull(SubscriptionView::build([], self::config(), 1, 1, [], self::NOW)['licence']);
        $this->assertSame('config', SubscriptionView::build(self::state(), self::config(['key' => 'bad']), 1, 1, [], self::NOW)['tone'], 'a setup problem wins');
        $this->assertFalse(SubscriptionView::build(self::state(), self::config(['key' => 'bad']), 1, 1, [], self::NOW)['can_ask'], 'nothing to ask with a setup problem');
        $old = SubscriptionView::build(self::state(), self::config(), 1, 1, [], self::NOW + 7 * 86400);
        $this->assertTrue($old['licence']['expired'], 'past exp the licence is shown as expired');
        $this->assertSame(-900, SubscriptionView::build(self::state(['skew' => -900]), self::config(), 1, 1, [], self::NOW)['skew'], 'a clock 15 minutes off is shown');
    }

    public function testTheButtonWaits(): void
    {
        $this->assertSame(['allowed' => false, 'until' => self::NOW + 30], SubscriptionView::canAsk(['attempt_at' => self::NOW - 30], self::NOW), 'a minute between presses');
        $this->assertSame(['allowed' => true, 'until' => self::NOW], SubscriptionView::canAsk(['attempt_at' => self::NOW - 60], self::NOW));
        $this->assertSame(['allowed' => false, 'until' => self::NOW + 500], SubscriptionView::canAsk(['attempt_at' => self::NOW - 600, 'retry_until' => self::NOW + 500], self::NOW), 'while HQ asks to wait');
        $this->assertTrue(SubscriptionView::canAsk([], self::NOW)['allowed']);
        $v = SubscriptionView::build(self::state(['attempt_at' => self::NOW - 10]), self::config(), 1, 1, [], self::NOW);
        $this->assertSame([false, self::NOW + 50], [$v['can_ask'], $v['ask_until']]);
    }
}

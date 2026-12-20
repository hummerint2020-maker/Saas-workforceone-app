<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\WhatsApp\Codes;
use WorkforceOne\WhatsApp\Eligibility;
use WorkforceOne\WhatsApp\LidSettings;
use WorkforceOne\WhatsApp\LogFilter;
use WorkforceOne\WhatsApp\LogRow;
use WorkforceOne\WhatsApp\MessageText;
use WorkforceOne\WhatsApp\Pacing;
use WorkforceOne\WhatsApp\PhoneNumber;
use WorkforceOne\WhatsApp\PollWindow;
use WorkforceOne\WhatsApp\ReplyParser;
use WorkforceOne\WhatsApp\UmGateway;
use WorkforceOne\WhatsApp\ApprovalSettings;
use WorkforceOne\WhatsApp\ApprovalEligibility;
use WorkforceOne\WhatsApp\DecisionReply;
use WorkforceOne\WhatsApp\WhatsAppSettings;

/** WhatsApp W1 (3.31.178, docs/tasks/whatsapp.md §12–13): the pure parts. */
final class WhatsAppTest extends TestCase
{
    public function testEgyptianNumbersInEveryUsualForm(): void
    {
        foreach (['01001234567', '0100 123 4567', '010-0123-4567', '+201001234567', '00201001234567', '201001234567', '1001234567',
                     '+2001001234567', '٠١٠٠١٢٣٤٥٦٧', '۰۱۰۰۱۲۳۴۵۶۷', '201001234567@s.whatsapp.net', '201001234567@c.us', "\u{200E}+20 100 123 4567"] as $raw) {
            $this->assertSame('+201001234567', PhoneNumber::normalise($raw), $raw);
        }
        $this->assertSame('+201551234567', PhoneNumber::normalise('01551234567'));
        $this->assertSame('+447700900123', PhoneNumber::normalise('+44 7700 900123'));
        $this->assertSame('+966501234567', PhoneNumber::normalise('00966501234567'));
        foreach (['', 'abc', '0223456789', '01301234567', '+20223456789', '12345@lid', '0100123456', '+1', '7700900123'] as $raw) {
            $this->assertNull(PhoneNumber::normalise($raw), $raw);
        }
        $this->assertSame('+20 ••••••••67', PhoneNumber::mask('+201001234567'));
        $this->assertSame('+20 100 123 4567', PhoneNumber::pretty('+201001234567'));
        $this->assertSame('201001234567', PhoneNumber::digits('+201001234567'));
    }

    public function testCodes(): void
    {
        $c = Codes::make(random_bytes(6));
        $this->assertSame(6, strlen($c));
        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{6}$/', $c);
        $this->assertSame('K7Q2MX', Codes::clean(' k7q2mx '));
        $this->assertSame('', Codes::clean('K7Q2M0'));   // 0 is never in a code
        $this->assertSame('', Codes::clean('K7Q2M'));
        $this->assertSame(Codes::hash('K7Q2MX', 'k'), Codes::hash('K7Q2MX', 'k'));
        $this->assertNotSame(Codes::hash('K7Q2MX', 'k'), Codes::hash('K7Q2MX', 'other'));
    }

    public function testWhatAMessageAsksFor(): void
    {
        $this->assertSame([ReplyParser::START, 'K7Q2MX'], array_slice(ReplyParser::parse('START K7Q2MX'), 0, 2));
        $this->assertSame([ReplyParser::START, 'K7Q2MX'], array_slice(ReplyParser::parse("  ابدأ   k7q2mx \n"), 0, 2));
        $this->assertSame([ReplyParser::START, 'K7Q2MX'], array_slice(ReplyParser::parse('start K7Q2MX'), 0, 2));
        $this->assertSame([ReplyParser::OTHER, ''], array_slice(ReplyParser::parse('START K7Q2MX please'), 0, 2));
        $this->assertSame([ReplyParser::OTHER, ''], array_slice(ReplyParser::parse('please START K7Q2MX'), 0, 2));
        $this->assertSame([ReplyParser::OTHER, ''], array_slice(ReplyParser::parse('START 000000'), 0, 2));
        $this->assertSame([ReplyParser::STOP, ''], array_slice(ReplyParser::parse('stop'), 0, 2));
        $this->assertSame([ReplyParser::STOP, ''], array_slice(ReplyParser::parse('إيقاف'), 0, 2));
        $this->assertSame([ReplyParser::HELP, ''], array_slice(ReplyParser::parse('مساعدة'), 0, 2));
        $this->assertSame([ReplyParser::OTHER, ''], array_slice(ReplyParser::parse('hello'), 0, 2));
        // W2: bare words sent as a swipe-reply to an approval prompt (the request comes from the message they answer).
        foreach (['1', '١', 'موافق', 'Approve', 'ok', 'نعم', ' yes. '] as $w) $this->assertSame([ReplyParser::APPROVE, '', ''], ReplyParser::parse($w), $w);
        $this->assertSame([ReplyParser::REJECT, '', ''], ReplyParser::parse('2'));
        $this->assertSame([ReplyParser::REJECT, '', 'we need you on the 15th'], ReplyParser::parse('2 we need you on the 15th'));
        $this->assertSame([ReplyParser::REJECT, '', "محتاجينك\nيوم 15"], ReplyParser::parse("رفض: محتاجينك\nيوم 15"));
        $this->assertSame([ReplyParser::REJECT, '', 'خليها 17'], ReplyParser::parse('٢ خليها 17'));
        $this->assertSame(500, mb_strlen(ReplyParser::parse('2 ' . str_repeat('x', 900))[2]));
        $this->assertSame(ReplyParser::OTHER, ReplyParser::parse('12')[0]);
        $this->assertSame(ReplyParser::OTHER, ReplyParser::parse('1 more thing')[0], 'approve is the whole message');
        $this->assertSame(ReplyParser::OTHER, ReplyParser::parse('notice')[0], '"no" only as a word');
        foreach (['لا مانع', 'لا بأس', 'no problem', '2-3 days is fine', '2.5 days ok', 'no, go ahead'] as $w) $this->assertSame(ReplyParser::OTHER, ReplyParser::parse($w)[0], $w . ': never a reject');
        $this->assertSame([ReplyParser::REJECT, '', ''], ReplyParser::parse('لا'));
        $this->assertSame([ReplyParser::REJECT, '', 'busy week'], ReplyParser::parse('reject: busy week'));
        $this->assertSame(ReplyParser::ECHO, ReplyParser::parse("1\nWorkforce One · Leave approval: Sara")[0], 'a pasted prompt is never a decision');
        // A pasted copy of our own message is never a command.
        $this->assertSame([ReplyParser::ECHO, ''], array_slice(ReplyParser::parse("Workforce One · Mona, START K7Q2MX\nSent with UnlimitedMessaging.app"), 0, 2));
        $this->assertSame([ReplyParser::ECHO, ''], array_slice(ReplyParser::parse('STOP Sent with UnlimitedMessaging.app'), 0, 2));
    }

    public function testTheSendRequestAndItsAnswers(): void
    {
        $r = UmGateway::sendRequest('um_live_KEY', 'acc_1', '+201001234567', 'Hi', true);
        $this->assertSame('POST', $r['method']);
        $this->assertSame('https://api.unlimitedmessaging.app/message', $r['url']);
        $this->assertSame('Bearer um_live_KEY', $r['headers']['Authorization']);
        $this->assertSame('application/json', $r['headers']['Content-Type']);
        $this->assertSame(['recipient' => '+201001234567', 'text' => 'Hi', 'priority' => 'transactional', 'accountId' => 'acc_1'], json_decode($r['body'], true));
        $this->assertStringNotContainsString('KEY', $r['body'] . $r['url']);
        $this->assertSame('normal', json_decode(UmGateway::sendRequest('k', '', '+1', 'x', false)['body'], true)['priority']);
        $this->assertArrayNotHasKey('accountId', json_decode(UmGateway::sendRequest('k', '', '+1', 'x', false)['body'], true));

        $ok = UmGateway::sendResult(201, '{"id":"msg_01","status":"PENDING"}');
        $this->assertSame(['ok', 'msg_01', 'PENDING'], [$ok['result'], $ok['id'], $ok['status']]);
        $this->assertSame('ok', UmGateway::sendResult(201, '{"dispatchId":"d","messages":[{"id":"msg_02"}]}')['result']);
        $this->assertSame('unknown', UmGateway::sendResult(200, '{}')['result']);
        $this->assertSame(['stop', 'auth'], array_values(array_intersect_key(UmGateway::sendResult(401, ''), ['result' => 1, 'code' => 1])));
        $this->assertSame('scope', UmGateway::sendResult(403, '')['code']);
        $this->assertSame('account', UmGateway::sendResult(404, '')['code']);
        foreach ([400, 409, 422] as $s) $this->assertSame('final', UmGateway::sendResult($s, '')['result'], (string) $s);
        $rate = UmGateway::sendResult(429, '', '120');
        $this->assertSame(['stop', 'rate', 120], [$rate['result'], $rate['code'], $rate['retry_after']]);
        $this->assertSame(60, UmGateway::sendResult(429, '')['retry_after']);
        $this->assertSame('retry', UmGateway::sendResult(500, '')['result']);
        $this->assertSame('retry', UmGateway::sendResult(0, '')['result']);
    }

    public function testReadingReceivedMessages(): void
    {
        $r = UmGateway::inboundRequest('k', 'acc_1', '2026-12-05T10:00:00.000Z', 2);
        $this->assertSame('GET', $r['method']);
        parse_str((string) parse_url($r['url'], PHP_URL_QUERY), $q);
        $this->assertSame(['direction' => 'IN', 'channel' => 'WHATSAPP', 'isGroup' => 'false', 'hasMedia' => 'false', 'after' => '2026-12-05T10:00:00.000Z',
            'sort' => 'asc', 'limit' => '100', 'page' => '2', 'messagingAccountId' => 'acc_1'], $q);
        $base = ['direction' => 'IN', 'fromMe' => false, 'sentViaUm' => false, 'isGroup' => false, 'channel' => 'WHATSAPP', 'messagingAccountId' => 'acc_1',
            'deletedAt' => null, 'attachments' => [], 'sentAt' => '2026-12-05T10:01:00.000Z', 'interlocutor' => '+201001234567', 'content' => 'START K7Q2MX'];
        $data = [['id' => 'm1'] + $base, ['id' => 'm2', 'direction' => 'OUT'] + $base, ['id' => 'm3', 'fromMe' => true] + $base,
            ['id' => 'm4', 'sentViaUm' => true] + $base, ['id' => 'm5', 'isGroup' => true] + $base, ['id' => 'm6', 'messagingAccountId' => 'acc_2'] + $base,
            ['id' => 'm7', 'deletedAt' => '2026-12-05'] + $base, ['id' => 'm8', 'attachments' => [['url' => 'x']]] + $base,
            ['id' => 'm9', 'interlocutor' => '123@lid'] + $base, ['id' => 'm10', 'channel' => 'SMS'] + $base, ['id' => 'm11', 'sentAt' => null, 'createdAt' => '2026-12-05T10:02:00Z'] + $base];
        $p = UmGateway::parseInbound((string) json_encode(['data' => $data, 'totalPages' => 3]), 'acc_1');
        $this->assertSame(3, $p['pages']);
        $this->assertSame(['m1', 'm9', 'm11'], array_column($p['items'], 'id'));
        $this->assertSame('+201001234567', $p['items'][0]['from']);
        $this->assertNull($p['items'][1]['from']);   // a hidden number cannot be matched
        $this->assertNull($p['items'][1]['lid'], 'too short to be a hidden id');
        $q = UmGateway::parseInbound((string) json_encode(['data' => [['id' => 'h1', 'interlocutor' => '214748364712345@lid'] + $base]]), 'acc_1');
        $this->assertSame('lid:214748364712345', $q['items'][0]['lid'], 'its hidden id, read only while hidden-number linking is on (3.31.181)');
        $this->assertNull($q['items'][0]['from']);
        $this->assertNull($p['items'][0]['lid'], 'a number has no hidden id');
        $this->assertSame('2026-12-05T10:02:00Z', $p['items'][2]['at']);
        $this->assertNull(UmGateway::parseInbound('<html>', 'acc_1'));

        parse_str((string) parse_url(UmGateway::outboundRequest('k', 'acc_1', 'T', '', 'desc')['url'], PHP_URL_QUERY), $oq);
        $this->assertSame(['OUT', 'desc', 'acc_1'], [$oq['direction'], $oq['sort'], $oq['messagingAccountId']]);
        $this->assertArrayNotHasKey('interlocutor', $oq);
        $o = UmGateway::parseOutbound((string) json_encode(['data' => [['id' => 'o1', 'direction' => 'OUT', 'interlocutor' => '201001234567@s.whatsapp.net', 'status' => 'undeliverable',
            'content' => "Hello\n\nSent with UnlimitedMessaging.app"]]]));
        $this->assertSame([['id' => 'o1', 'to' => '+201001234567', 'status' => 'UNDELIVERABLE', 'hash' => hash('sha256', 'Hello')]], $o);
    }

    public function testAccounts(): void
    {
        $list = UmGateway::parseAccounts((string) json_encode([['id' => 'a1', 'channel' => 'WHATSAPP_BAILYES', 'status' => 'ACTIVE', 'phone' => '201001234567', 'sendIntervalSeconds' => 5, 'syncExternalMessages' => true],
            ['id' => 'a2', 'channel' => 'EMAIL', 'status' => 'ACTIVE'], ['id' => 'a3', 'channel' => 'WHATSAPP_WHATSMEOW', 'status' => 'inactive', 'syncExternalMessages' => false]]));
        $this->assertSame(['a1', 'a3'], array_column($list, 'id'));
        $this->assertSame(['ACTIVE', '+201001234567', true, 5], [$list[0]['status'], $list[0]['phone'], $list[0]['sync'], $list[0]['interval']]);
        $this->assertSame(['INACTIVE', false], [$list[1]['status'], $list[1]['sync']]);
        $this->assertSame('a1', UmGateway::parseAccounts((string) json_encode(['data' => [['id' => 'a1', 'channel' => 'WHATSAPP', 'status' => 'ACTIVE']]]))[0]['id']);
        $this->assertSame('BLOCKED', UmGateway::parseAccount((string) json_encode(['id' => 'a1', 'status' => 'BLOCKED', 'blockedUntil' => '2026-12-06T00:00:00Z']))['status']);
        $this->assertNull(UmGateway::parseAccount('null'));
        $this->assertSame('https://api.unlimitedmessaging.app/account/a%2F1', UmGateway::accountRequest('k', 'a/1')['url']);
        $this->assertSame('refused [key] for [number]', UmGateway::errorText('refused um_live_SECRET for +201001234567', 'um_live_SECRET'));
    }

    public function testMessageTexts(): void
    {
        $t = MessageText::compose('Leave', 'Mona', 'a decision was made on your leave request. Open:', 'https://x.test/app/?ews_nid=8');
        $this->assertSame('Workforce One · Leave: Mona, a decision was made on your leave request. Open: https://x.test/app/?ews_nid=8', $t);
        $this->assertSame('Workforce One · الإجازات: منى، تم البت في طلب إجازتك.', MessageText::compose('الإجازات', 'منى', 'تم البت في طلب إجازتك.', ''));
        $long = MessageText::compose('Leave', 'Mona', str_repeat('word ', 200), 'https://x.test/l');
        $this->assertLessThanOrEqual(MessageText::NOTIFY_MAX, mb_strlen($long));
        $this->assertStringEndsWith(' https://x.test/l', $long);
        $this->assertSame('Hello', MessageText::stripWatermark("Hello\nSent with UnlimitedMessaging.app"));
        $this->assertSame('Hello', MessageText::stripWatermark('Hello'));
        $this->assertSame('Mona', MessageText::firstName('  Mona Adel '));
        $this->assertSame('b', MessageText::variant(['a', 'b', 'c'], 4));
        $this->assertSame(MessageText::variant(['a', 'b'], 7), MessageText::variant(['a', 'b'], 7));
    }

    public function testPacing(): void
    {
        $s = WhatsAppSettings::get(null);
        $c = ['person_day' => 0, 'person_hour' => 0, 'site_day' => 0, 'site_minute' => 0];
        $this->assertSame(Pacing::SEND, Pacing::decide($s, $c, false, false));
        $this->assertSame(Pacing::WAIT, Pacing::decide($s, ['person_day' => 8] + $c, false, false));
        $this->assertSame(Pacing::SEND, Pacing::decide($s, ['person_day' => 8] + $c, false, true));   // an answer to them is never held
        $this->assertSame(Pacing::LATER, Pacing::decide($s, ['person_hour' => 4] + $c, false, false));
        $this->assertSame(Pacing::LATER, Pacing::decide($s, ['site_minute' => 4] + $c, false, true));
        $this->assertSame(Pacing::WAIT, Pacing::decide($s, ['site_day' => 50] + $c, true, false));     // the slow start: 50 a day
        $this->assertSame(Pacing::SEND, Pacing::decide($s, ['site_day' => 50] + $c, false, false));
        $this->assertSame(Pacing::WAIT, Pacing::decide($s, ['site_day' => 200] + $c, false, false));
        // The Sign In / Out reminders: no daily limit (owner, 2026-12-06); the minute and the hour still hold.
        $this->assertSame(Pacing::SEND, Pacing::decide($s, ['person_day' => 8, 'site_day' => 200] + $c, false, false, true));
        $this->assertSame(Pacing::SEND, Pacing::decide($s, ['site_day' => 50] + $c, true, false, true));
        $this->assertSame(Pacing::LATER, Pacing::decide($s, ['person_hour' => 4] + $c, false, false, true));
        $this->assertSame(Pacing::LATER, Pacing::decide($s, ['site_minute' => 4] + $c, false, false, true));
        $this->assertSame('', Pacing::reason($s, ['person_day' => 8, 'site_day' => 200] + $c, false, false, true));
        $this->assertSame('person_hour', Pacing::reason($s, ['person_hour' => 4] + $c, false, false, true));
        $this->assertTrue(Pacing::quiet(23 * 60, 22 * 60, 7 * 60));
        $this->assertTrue(Pacing::quiet(3 * 60, 22 * 60, 7 * 60));
        $this->assertFalse(Pacing::quiet(7 * 60, 22 * 60, 7 * 60));
        $this->assertFalse(Pacing::quiet(12 * 60, 22 * 60, 7 * 60));
        $this->assertTrue(Pacing::quiet(13 * 60, 12 * 60, 14 * 60));
        $this->assertFalse(Pacing::quiet(13 * 60, 600, 600));
        $this->assertSame(480, Pacing::untilOpen(23 * 60, 22 * 60, 7 * 60));
        $this->assertSame(0, Pacing::untilOpen(12 * 60, 22 * 60, 7 * 60));
        for ($i = -20; $i < 40; $i++) { $g = Pacing::gap($i); $this->assertTrue($g >= 4 && $g <= 12); }
        $this->assertTrue(Pacing::warm(0, 1000, 14));
        $this->assertTrue(Pacing::warm(1000, 1000 + 13 * 86400, 14));
        $this->assertFalse(Pacing::warm(1000, 1000 + 14 * 86400, 14));
        $this->assertFalse(Pacing::warm(0, 1000, 0));
        $this->assertSame(-1, Pacing::minutes('24:00'));
    }

    public function testThePollWindow(): void
    {
        $now = 1_800_000_000;
        $this->assertSame($now - 3600 - 600, PollWindow::after(0, $now - 3600, $now, 24));
        $this->assertSame($now - 60 - 600, PollWindow::after($now - 60, 0, $now, 24));
        $this->assertSame($now - 24 * 3600, PollWindow::after($now - 30 * 86400, 0, $now, 24));   // never further back than the catch-up
        $this->assertSame(500, PollWindow::advance(500, 400));
        $this->assertSame(600, PollWindow::advance(500, 600));
        $this->assertTrue(PollWindow::tooOld($now - 25 * 3600, $now, 24));
        $this->assertFalse(PollWindow::tooOld($now - 23 * 3600, $now, 24));
        $this->assertFalse(PollWindow::tooOld(0, $now, 24));
        $this->assertTrue(PollWindow::late($now - 7201, $now));
        $this->assertFalse(PollWindow::late($now - 60, $now));
        $this->assertSame(1764928800, PollWindow::time('2025-12-05T10:00:00.000Z'));
        $this->assertSame(0, PollWindow::time('not a time'));
        $this->assertSame('2025-12-05T10:00:00.000Z', PollWindow::iso(1764928800));
    }

    public function testSettings(): void
    {
        $d = WhatsAppSettings::get(null);
        $this->assertSame([8, 4, 200, 4, 14, 50, '22:00', '07:00', 1, 12, 180, 30], [$d['person_daily'], $d['person_hourly'], $d['site_daily'], $d['site_per_minute'],
            $d['warmup_days'], $d['warmup_daily'], $d['quiet_from'], $d['quiet_until'], $d['include_link'], $d['notify_ttl_hours'], $d['reconfirm_days'], $d['retention_days']]);
        $this->assertSame(5, WhatsAppSettings::get(['person_daily' => 5, 'site_daily' => 99999])['person_daily']);
        $this->assertSame(200, WhatsAppSettings::get(['site_daily' => 99999])['site_daily']);
        [$s, $e] = WhatsAppSettings::fromPost(['wa_person_daily' => '6', 'wa_quiet_from' => '21:30', 'wa_include_link' => '1']);
        $this->assertSame(['', 6, '21:30', 1], [$e, $s['person_daily'], $s['quiet_from'], $s['include_link']]);
        $this->assertSame(['person_daily' => 6, 'quiet_from' => '21:30'], WhatsAppSettings::stored($s));
        $this->assertSame('wa_limits', WhatsAppSettings::fromPost(['wa_person_daily' => '0'])[1]);
        $this->assertSame('wa_limits', WhatsAppSettings::fromPost(['wa_person_daily' => 'x'])[1]);
        $this->assertSame('wa_limits', WhatsAppSettings::fromPost(['wa_person_daily' => '3', 'wa_person_hourly' => '4'])[1]);
        $this->assertSame('wa_quiet', WhatsAppSettings::fromPost(['wa_quiet_from' => '25:00'])[1]);
        $this->assertSame(0, WhatsAppSettings::fromPost([])[0]['include_link']);
        $this->assertSame(['schedule', 'signout_reminder', 'smart_nudge'], WhatsAppSettings::FULL_TEXT);   // the schedule's change and the Sign In / Out reminders go as they are (owner, 2026-12-06)
        $kinds = ['leave', 'task', 'schedule'];
        $this->assertSame(['leave' => 1, 'task' => 0, 'schedule' => 1], WhatsAppSettings::policy(null, $kinds));
        $this->assertSame(['leave' => 0, 'task' => 1, 'schedule' => 1], WhatsAppSettings::policy(['leave' => 0, 'task' => 1], $kinds));
        $this->assertSame(['leave' => 1, 'task' => 0, 'schedule' => 0, '_reminders' => 1], WhatsAppSettings::policyFromPost(['leave' => '1', 'evil' => 1], $kinds));
    }

    public function testEligibility(): void
    {
        $now = 1_800_000_000;
        $s = WhatsAppSettings::get(null);
        $p = ['leave' => 1, 'task' => 0];
        $c = (object) ['state' => 'confirmed', 'confirmed_at' => gmdate('Y-m-d H:i:s', $now - 86400), 'prefs' => '["swap"]'];
        $this->assertSame('', Eligibility::why($c, $p + ['swap' => 1], $s, 'leave', $now));
        $this->assertSame('kind_off', Eligibility::why($c, $p, $s, 'task', $now));          // the admin's column first
        $this->assertSame('kind_off', Eligibility::why(null, $p, $s, 'task', $now));
        $this->assertSame('not_linked', Eligibility::why(null, $p, $s, 'leave', $now));
        foreach (['pending' => 'not_linked', 'off' => 'not_linked', 'paused' => 'paused', 'stopped' => 'stopped'] as $state => $why)
            $this->assertSame($why, Eligibility::why((object) ['state' => $state], $p, $s, 'leave', $now), $state);
        $this->assertSame('person_off', Eligibility::why($c, $p + ['swap' => 1], $s, 'swap', $now));
        $old = (object) ['state' => 'confirmed', 'confirmed_at' => gmdate('Y-m-d H:i:s', $now - 180 * 86400 - 1), 'prefs' => ''];
        $this->assertSame('reconfirm', Eligibility::why($old, $p, $s, 'leave', $now));
        $edge = (object) ['state' => 'confirmed', 'confirmed_at' => gmdate('Y-m-d H:i:s', $now - 180 * 86400 + 1), 'prefs' => 'not json'];
        $this->assertSame('', Eligibility::why($edge, $p, $s, 'leave', $now));
        $this->assertSame('', Eligibility::why($old, $p, ['reconfirm_days' => 0] + $s, 'leave', $now));
    }

    public function testPacingNamesTheLimit(): void
    {
        $s = WhatsAppSettings::get(null);
        $c = ['person_day' => 0, 'person_hour' => 0, 'site_day' => 0, 'site_minute' => 0];
        $this->assertSame('', Pacing::reason($s, $c, false, false));
        $this->assertSame('site_minute', Pacing::reason($s, ['site_minute' => 4] + $c, false, true));
        $this->assertSame('warmup', Pacing::reason($s, ['site_day' => 50] + $c, true, false));
        $this->assertSame('site_day', Pacing::reason($s, ['site_day' => 200] + $c, true, false));
        $this->assertSame('person_day', Pacing::reason($s, ['person_day' => 8] + $c, false, false));
        $this->assertSame('', Pacing::reason($s, ['person_day' => 8] + $c, false, true));   // an answer is never held by the person's limits
        $this->assertSame('person_hour', Pacing::reason($s, ['person_hour' => 4] + $c, false, false));
        $this->assertSame(5, $s['alert_failed_daily']);
        $this->assertSame(0, WhatsAppSettings::get(['alert_failed_daily' => 0])['alert_failed_daily']);
    }

    public function testInboundNamesTheMessageItAnswers(): void
    {
        $body = json_encode(['data' => [
            ['id' => 'in_1', 'direction' => 'IN', 'interlocutor' => '+201001234567', 'content' => '1', 'sentAt' => '2026-12-06T10:00:00.000Z', 'replyToMessageId' => 'msg_abc', 'replyToExternalId' => 'wamid.X'],
            ['id' => 'in_2', 'direction' => 'IN', 'interlocutor' => '+201001234567', 'content' => 'hi', 'sentAt' => '2026-12-06T10:01:00.000Z', 'replyToMessageId' => null],
        ], 'totalPages' => 1]);
        $items = UmGateway::parseInbound($body, '')['items'];
        $this->assertSame(['msg_abc', 'wamid.X'], [$items[0]['reply_to'], $items[0]['reply_ext']]);
        $this->assertSame(['', ''], [$items[1]['reply_to'], $items[1]['reply_ext']], 'no swipe: empty');
    }

    public function testApprovalSettings(): void
    {
        $this->assertSame(['leave' => 0, 'max_days' => 3.0, 'daily' => 20, 'hours' => 24, 'on_at' => 0], ApprovalSettings::get(null), 'off by default; owner Q10');
        $this->assertSame(2.5, ApprovalSettings::get(['max_days' => '2.4'])['max_days'], 'half days');
        $this->assertSame(20, ApprovalSettings::get(['daily' => 0])['daily'], 'out of bounds: the default');
        $on = ApprovalSettings::fromPost(['wa_approve_leave' => '1', 'wa_approve_max_days' => '2', 'wa_approve_daily' => '10', 'wa_approve_hours' => '12'], ApprovalSettings::DEFAULTS, 1000);
        $this->assertSame(['leave' => 1, 'max_days' => 2.0, 'daily' => 10, 'hours' => 12, 'on_at' => 1000], $on);
        $this->assertSame(1000, ApprovalSettings::fromPost(['wa_approve_leave' => '1'], $on, 5000)['on_at'], 'kept while it stays on');
        $this->assertSame(0, ApprovalSettings::fromPost([], $on, 5000)['on_at'], 'off: cleared');
        $this->assertSame('wa_approve_limits', ApprovalSettings::fromPost(['wa_approve_leave' => '1', 'wa_approve_daily' => '500'], $on, 1));
        $this->assertSame('wa_approve_limits', ApprovalSettings::fromPost(['wa_approve_hours' => '2.5'], $on, 1));
        $this->assertSame('wa_approve_limits', ApprovalSettings::fromPost(['wa_approve_max_days' => 'x'], $on, 1));
    }

    public function testApprovalEligibility(): void
    {
        $s = ['leave' => 1, 'max_days' => 3.0, 'daily' => 20];
        $c = (object) ['state' => 'confirmed', 'approve' => 1];
        $f = ['requester_user_id' => 7, 'days' => 2.0];
        $this->assertSame('', ApprovalEligibility::why($c, $s, 5, $f, false, true, 0));
        $this->assertSame('off', ApprovalEligibility::why($c, ['leave' => 0] + $s, 5, $f, false, true, 0));
        $this->assertSame('not_linked', ApprovalEligibility::why(null, $s, 5, $f, false, true, 0));
        $this->assertSame('not_linked', ApprovalEligibility::why((object) ['state' => 'paused', 'approve' => 1], $s, 5, $f, false, true, 0));
        $this->assertSame('reconfirm', ApprovalEligibility::why($c, $s, 5, $f, true, true, 0));
        $this->assertSame('not_opted', ApprovalEligibility::why((object) ['state' => 'confirmed', 'approve' => 0], $s, 5, $f, false, true, 0));
        $this->assertSame('gone', ApprovalEligibility::why($c, $s, 5, null, false, true, 0));
        $this->assertSame('self', ApprovalEligibility::why($c, $s, 7, $f, false, true, 0), 'their own request: in the app');
        $this->assertSame('days', ApprovalEligibility::why($c, $s, 5, ['days' => 3.5] + $f, false, true, 0));
        $this->assertSame('', ApprovalEligibility::why($c, $s, 5, ['days' => 3.0] + $f, false, true, 0), 'up to 3 days included');
        $this->assertSame('account', ApprovalEligibility::why($c, $s, 5, $f, false, false, 0));
        $this->assertSame('cap', ApprovalEligibility::why($c, $s, 5, $f, false, true, 20));
    }

    public function testDecisionReplies(): void
    {
        $this->assertSame(['state' => 'used', 'outcome' => 'approved', 'reply' => 'approved'], DecisionReply::map('done', 'APPROVED'));
        $this->assertSame('rejected', DecisionReply::map('rejected', 'REJECTED')['outcome']);
        $this->assertSame('rejected', DecisionReply::map('done', 'REJECTED')['outcome']);
        $this->assertSame('advanced', DecisionReply::map('done', 'WAITING_LEVEL_2')['outcome']);
        $this->assertSame(['state' => 'void', 'outcome' => 'decided', 'reply' => 'decided'], DecisionReply::map('done', ''), 'no longer waiting');
        $this->assertSame('moved', DecisionReply::map('moved', '')['outcome']);
        foreach (['access', 'self', 'employee'] as $c) $this->assertSame('access', DecisionReply::map($c, '')['outcome']);
        $this->assertSame(['state' => 'open', 'outcome' => '', 'reply' => 'note'], DecisionReply::map('note', ''), 'reason needed: try again');
        $this->assertSame('open', DecisionReply::map('save', '')['state']);
        $this->assertSame(['state' => 'void', 'outcome' => 'failed', 'reply' => 'failed'], DecisionReply::map('balance', ''));
    }

    public function testTimelyReminders(): void
    {
        $now = 1_800_000_000;
        $mid = $now + 5 * 3600;   // local midnight in 5 hours
        $this->assertSame($now + 12 * 3600, WhatsAppSettings::expiry('schedule', $now, $mid, 12));
        $this->assertSame($now + 3600, WhatsAppSettings::expiry('smart_nudge', $now, $mid, 12), 'the Sign In reminder: an hour at most');
        $this->assertSame($now + 3600, WhatsAppSettings::expiry('smart_nudge', $now, $mid, 0), 'a TTL of 0 counts as an hour');
        $this->assertSame($mid, WhatsAppSettings::expiry('signout_reminder', $now, $mid, 12), 'the Sign Out reminder: by midnight');
        $this->assertSame($now + 2 * 3600, WhatsAppSettings::expiry('signout_reminder', $now, $now + 9 * 3600, 2), '...or the TTL, if sooner');
        $this->assertSame($now + 60, WhatsAppSettings::expiry('signout_reminder', $now, $now + 10, 12), '...never already expired');
        $this->assertTrue(WhatsAppSettings::timely('smart_nudge'));
        $this->assertTrue(WhatsAppSettings::timely('signout_reminder'));
        $this->assertFalse(WhatsAppSettings::timely('schedule'));
        $this->assertContains('signout_reminder', WhatsAppSettings::FULL_TEXT);
        // On by default, for the employee to choose on My Profile (owner, 2026-12-06).
        $kinds = ['schedule', 'task', 'signout_reminder', 'smart_nudge'];
        $this->assertSame(['schedule' => 1, 'task' => 0, 'signout_reminder' => 1, 'smart_nudge' => 1], WhatsAppSettings::policy(null, $kinds));
        $old = ['schedule' => 1, 'task' => 0, 'signout_reminder' => 0, 'smart_nudge' => 0];   // saved before the reminders were added
        $this->assertSame(['schedule' => 1, 'task' => 0, 'signout_reminder' => 1, 'smart_nudge' => 1], WhatsAppSettings::policy($old, $kinds), 'on once for a column saved before');
        $new = WhatsAppSettings::policyFromPost(['schedule' => 1], $kinds);
        $this->assertSame(1, $new['_reminders']);
        $this->assertSame(['schedule' => 1, 'task' => 0, 'signout_reminder' => 0, 'smart_nudge' => 0], WhatsAppSettings::policy($new, $kinds), 'turned off since: kept off');
    }

    public function testLogRows(): void
    {
        $now = 1_800_000_000;
        $ok = ['status' => 'ACTIVE', 'stop_until' => 0];
        $d = function (array $r, array $h = []) use ($now, $ok) { return LogRow::describe((object) $r, $h ?: $ok, $now); };
        $this->assertSame(['sent', '', 'ok'], array_values($d(['status' => 'sent', 'gw_status' => 'SENT'])));
        $this->assertSame(['delivered', 'delivered', 'ok'], array_values($d(['status' => 'sent', 'gw_status' => 'DELIVERED'])));
        $this->assertSame(['delivered', 'read', 'ok'], array_values($d(['status' => 'sent', 'gw_status' => 'read'])));
        $this->assertSame(['sent', 'summary', 'ok'], array_values($d(['status' => 'merged'])));
        $this->assertSame(['waiting', 'quiet', 'wait'], array_values($d(['status' => 'queued', 'reason' => 'quiet'])));
        $this->assertSame('', $d(['status' => 'queued', 'reason' => ''])['reason']);
        $this->assertSame('disconnected', $d(['status' => 'queued', 'reason' => ''], ['status' => 'INACTIVE'])['reason']);
        $this->assertSame('gw_paused', $d(['status' => 'queued', 'reason' => ''], ['status' => 'ACTIVE', 'stop_until' => $now + 60])['reason']);
        // The number's state now wins over an older hold (review 12).
        $this->assertSame('disconnected', $d(['status' => 'queued', 'reason' => 'quiet'], ['status' => 'INACTIVE'])['reason']);
        $this->assertSame('gw_paused', $d(['status' => 'sending', 'reason' => 'person_hour'], ['status' => 'ACTIVE', 'stop_until' => $now + 60])['reason']);
        $this->assertSame(['waiting', 'checking', 'wait'], array_values($d(['status' => 'unknown'])));
        $this->assertSame(['not_sent', 'disconnected', 'bad'], array_values($d(['status' => 'expired', 'reason' => 'disconnected'])));
        $this->assertSame('ttl', $d(['status' => 'expired', 'reason' => ''])['reason']);
        $this->assertSame(['failed', 'undeliverable', 'bad'], array_values($d(['status' => 'failed', 'reason' => 'undeliverable'])));
        $this->assertSame('gw_error', $d(['status' => 'failed'])['reason']);
        $this->assertSame(['status' => ['sent'], 'gw' => ['DELIVERED', 'READ']], LogRow::filter('delivered'));
        $this->assertSame(['status' => ['queued', 'sending', 'unknown'], 'gw' => []], LogRow::filter('waiting'));
        $this->assertSame(['status' => [], 'gw' => []], LogRow::filter('nonsense'));
    }

    public function testLogFilters(): void
    {
        $k = ['leave', 'schedule'];
        $f = LogFilter::fromQuery([], '2026-12-05', $k);
        $this->assertSame(['', 0, '', '7', '2026-11-29', '2026-12-05', 0, 0], array_values($f));
        $f = LogFilter::fromQuery(['outcome' => 'failed', 'user' => '12', 'kind' => 'leave', 'period' => 'today', 'before' => '900'], '2026-12-05', $k);
        $this->assertSame(['failed', 12, 'leave', 'today', '2026-12-05', '2026-12-05', 900, 0], array_values($f));
        $f = LogFilter::fromQuery(['outcome' => 'x', 'kind' => 'evil', 'period' => '30', 'user' => '-3'], '2026-12-05', $k);
        $this->assertSame(['', 0, '', '30', '2026-11-06', '2026-12-05'], array_slice(array_values($f), 0, 6));
        $f = LogFilter::fromQuery(['period' => 'custom', 'from' => '2026-12-04', 'to' => '2026-10-01'], '2026-12-05', $k);
        $this->assertSame(['2026-11-06', '2026-12-04'], [$f['from'], $f['to']]);   // swapped, clamped to the 30 days kept
        $f = LogFilter::fromQuery(['period' => 'custom', 'from' => '2026-02-31', 'to' => '2027-01-01'], '2026-12-05', $k);
        $this->assertSame(['2026-11-29', '2026-12-05'], [$f['from'], $f['to']]);   // an impossible date and the future
        $this->assertSame('7', LogFilter::fromQuery(['period' => 'year'], '2026-12-05', $k)['period']);
    }

    /** Hidden numbers (3.31.181, docs/tasks/whatsapp-lid.md). */
    public function testHiddenIds(): void
    {
        $this->assertSame('lid:123456789', PhoneNumber::hiddenId('123456789@lid'));
        $this->assertSame('lid:123456789', PhoneNumber::hiddenId(' 123456789:12@lid '), 'the device suffix is dropped');
        foreach (['abc@lid', '@lid', '1234@lid', '123456789@s.whatsapp.net', '+201001234567', '', str_repeat('1', 25) . '@lid', '12345@lid.x'] as $bad) {
            $this->assertNull(PhoneNumber::hiddenId($bad), $bad);
        }
        $this->assertNull(PhoneNumber::normalise('123456789@lid'), 'still not a number');
        $this->assertSame(20, Codes::LID_BAD_SITE_PER_HOUR);
        $this->assertGreaterThan(Codes::BAD_PER_HOUR, Codes::LID_BAD_SITE_PER_HOUR);
    }

    public function testLidSettings(): void
    {
        $this->assertSame(['on' => 0, 'made' => 0, 'on_at' => 0], LidSettings::get(null));
        $this->assertSame(['on' => 0, 'made' => 0, 'on_at' => 0], LidSettings::get('x'));
        $this->assertSame(['on' => 1, 'made' => 1, 'on_at' => 50], LidSettings::get(['on' => '1', 'made' => 1, 'on_at' => '50']));
        $off = LidSettings::get(null);
        $this->assertSame(['on' => 1, 'made' => 1, 'on_at' => 100], LidSettings::fromPost(['wa_lid' => '1'], $off, 100, true));
        $on = ['on' => 1, 'made' => 1, 'on_at' => 100];
        $this->assertSame($on, LidSettings::fromPost(['wa_lid' => '1'], $on, 500, true), 'saved again: the first time stays');
        $this->assertSame(['on' => 0, 'made' => 1, 'on_at' => 0], LidSettings::fromPost([], $on, 500, true), 'off: the columns stay made');
        $this->assertSame(['on' => 0, 'made' => 0, 'on_at' => 0], LidSettings::fromPost([], $off, 500, false), 'never on: nothing made');
    }
}

<?php
namespace WorkforceOne\Ai;

if (!defined('ABSPATH')) exit;

/**
 * One question to Gemini, tried in order (the planner's order, 3.31.170), inside one time budget (3.31.215):
 *  - a model this key may not use → ask which it may, keep the best, once more;
 *  - the limit (429) → another model, kept;
 *  - busy, or not reached → once more after a pause, then another model (not kept);
 *  - one that kept us waiting to the end is not asked again: another model at once, or the same one when there is no other.
 * The deadline is shared by every request, the pauses and the list of models: nothing starts with less than MIN seconds left, and nothing is
 * waited for past it. Pure: the requests, the clock and the pause are given.
 */
final class ModelLadder
{
    /** Seconds: a request with less than this left is not started; another try is not begun with this or less (as since 3.31.170). */
    public const MIN = 5;
    public const TRY = 15;
    /** The pause before a busy model is asked again; the longest wait for the list of models. */
    public const PAUSE = 2;
    public const LIST_WAIT = 15;

    /** @var callable(string,int):array{0:int,1:string,2:string,3:string} model, wait → status (0: not reached), body, Retry-After, why */
    private $post;
    /** @var callable(list<string>,bool,int):string models left out, keep it, wait → a model, '' when none */
    private $list;
    /** @var callable():float */
    private $clock;
    /** @var callable(int):void */
    private $sleep;

    public function __construct(callable $post, callable $list, callable $clock, callable $sleep)
    {
        $this->post = $post;
        $this->list = $list;
        $this->clock = $clock;
        $this->sleep = $sleep;
    }

    /** How long a request may be waited for, in whole seconds: at most $want, never past the deadline; 0: do not start it. */
    public static function room(float $want, float $left): int
    {
        $s = (int) floor(min($want, $left));
        return $s < self::MIN ? 0 : $s;
    }

    /**
     * @param float $deadline on the clock given
     * @param bool $once one request, whatever it answers: no other try
     * @return array{status:int,body:string,retry:string,err:string,model:string,tries:list<string>,fail:?array<string,mixed>,other:bool} other: a model asked because the first was busy or silent answered
     */
    public function run(string $model, float $timeout, float $deadline, bool $once = false): array
    {
        $o = ['status' => 0, 'body' => '', 'retry' => '', 'err' => 'no time left', 'model' => $model, 'tries' => [], 'fail' => ['error' => 'reach'], 'other' => false];
        $silent = false;
        $ask = function (string $m) use (&$o, &$silent, $timeout, $deadline): bool {
            $wait = self::room($timeout, $this->left($deadline));
            if ($wait === 0) return false;
            $t = ($this->clock)();
            [$o['status'], $o['body'], $o['retry'], $o['err']] = ($this->post)($m, $wait);
            $silent = $o['status'] === 0 && ($this->clock)() - $t >= $wait - 1;
            $o['model'] = $m;
            $o['tries'][] = $m . ' ' . ($o['status'] ?: 'timeout');
            $o['fail'] = Gemini::failure($o['status'], $o['body'], $o['retry']);
            return true;
        };
        $ask($model);
        if ($once) return $o;
        $is = static function (array $o, string ...$e): bool { return $o['fail'] !== null && in_array($o['fail']['error'], $e, true); };
        $again = function () use ($timeout, $deadline): bool { return $this->left($deadline) > min(self::TRY, $timeout); };
        if ($is($o, 'model') && $again()) {
            $other = $this->another([], true, $deadline);
            if ($other !== '' && $other !== $o['model']) $ask($other);
        }
        if ($is($o, 'quota') && $again()) {
            $other = $this->another([$o['model']], true, $deadline);
            if ($other !== '') $ask($other);
        }
        if ($is($o, 'busy', 'reach') && $again()) {
            if (!$silent) {
                ($this->sleep)(self::PAUSE);
                $ask($o['model']);
            }
            if ($is($o, 'busy', 'reach') && $again()) {
                $first = $o['model'];
                $other = $this->another([$first], false, $deadline);
                if ($other !== '') $o['other'] = $ask($other) && $o['fail'] === null;
                elseif ($silent && $again()) $ask($first);
            }
        }
        return $o;
    }

    /** Another model; not looked for when no time would be left to ask it. @param list<string> $exclude */
    private function another(array $exclude, bool $keep, float $deadline): string
    {
        $wait = self::room(self::LIST_WAIT, $this->left($deadline) - self::MIN);
        return $wait === 0 ? '' : (string) ($this->list)($exclude, $keep, $wait);
    }

    private function left(float $deadline): float
    {
        return $deadline - ($this->clock)();
    }
}

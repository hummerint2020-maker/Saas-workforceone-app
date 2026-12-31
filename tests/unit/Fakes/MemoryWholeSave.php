<?php
namespace WorkforceOne\Tests\Fakes;

use WorkforceOne\Platform\WholeSave;

/** WholeSave without a database: what it was asked to do, in order; $answer replaces the answer (a lost connection). */
final class MemoryWholeSave implements WholeSave
{
    /** @var list<string> */
    public $log = [];
    /** @var string|null */
    public $answer = null;
    /** @var array{0:string,1:int}|null what was being saved */
    public $about = null;

    public function run(callable $work, ?callable $kept = null, ?object $on = null)
    {
        $this->log[] = 'begin';
        $result = $work();
        if ($result === true && $this->answer !== null) $result = $this->answer;
        $this->log[] = $result === true ? 'commit' : 'rollback';
        return $result;
    }

    public function one(callable $write, ?callable $kept = null, ?object $on = null)
    {
        $result = $write();
        $this->log[] = 'one';
        return $result === false || $this->answer !== null ? ($this->answer ?? self::FAILED) : $result;
    }

    public function about(string $entity, int $id): void { $this->about = [$entity, $id]; }
    public function connection(): ?object { return null; }
    public function same(?object $on): bool { return true; }
    public function lost(): bool { return $this->answer !== null; }
    public function uncertain(): bool { return false; }
}

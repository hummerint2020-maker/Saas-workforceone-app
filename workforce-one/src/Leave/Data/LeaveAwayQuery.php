<?php
namespace WorkforceOne\Leave\Data;

if (!defined('ABSPATH')) exit;

/** Who is on leave between two days, waiting leaves too (3.31.226): active employees only. A read model. */
interface LeaveAwayQuery
{
    /**
     * @param bool $names only for the approver's card: nothing else needs them
     * @return array{leaves:list<array{id:int,employee:int,department:int,type:int,unplanned:bool,start:string,end:string,waiting:bool,name:string}>,connection:string}|null null: the read failed
     */
    public function between(string $from, string $to, bool $names = false): ?array;
    /** The leave types, active or not, by id. @return list<object> */
    public function types(): array;
    /** Active people by department; 0 = the whole company. @return array<int,int>|null */
    public function heads(): ?array;
}

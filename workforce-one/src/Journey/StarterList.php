<?php
namespace WorkforceOne\Journey;

if (!defined('ABSPATH')) exit;

/** The suggested list of someone's first days (3.31.222): a start, to be changed. Saved as text in the language of whoever presses the button. */
final class StarterList
{
    /** @return list<array{title:string,owner:string,day_offset:int}> */
    public static function join(): array
    {
        $rows = [
            [__('The contract is signed', 'workforce-one'), 'hr', -5],
            [__('ID, certificates and a photo received', 'workforce-one'), 'hr', -3],
            [__('Laptop and email account ready', 'workforce-one'), 'it', -2],
            [__('The first week\'s schedule', 'workforce-one'), 'manager', -2],
            [__('Choose a colleague to welcome them', 'workforce-one'), 'manager', -2],
            [__('Show them the app and the first Sign In', 'workforce-one'), 'hr', 0],
            [__('Receive the laptop and the access card', 'workforce-one'), 'employee', 0],
            [__('Meet the team', 'workforce-one'), 'manager', 1],
            [__('Bank details for the salary', 'workforce-one'), 'payroll', 2],
            [__('Read the company rules', 'workforce-one'), 'employee', 3],
            [__('The first talk with the manager', 'workforce-one'), 'manager', 4],
        ];
        return array_map(function ($r) { return ['title' => (string) $r[0], 'owner' => $r[1], 'day_offset' => $r[2]]; }, $rows);
    }
}

<?php
namespace WorkforceOne\Journey;

if (!defined('ABSPATH')) exit;

/** The suggested lists of someone's first days (3.31.222) and of their leaving (3.31.224): a start, to be changed. Saved as text in the language of whoever presses the button. */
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
        return self::rows($rows);
    }

    /** @return list<array{title:string,owner:string,day_offset:int}> */
    public static function leave(): array
    {
        return self::rows([
            [__('Hand the work over to a colleague', 'workforce-one'), 'manager', -3],
            [__('Move the work files to the team folder', 'workforce-one'), 'employee', -1],
            [__('Check the advance and the leave balance', 'workforce-one'), 'payroll', -1],
            [__('Take back the laptop and the access card', 'workforce-one'), 'it', 0],
            [__('Experience letter', 'workforce-one'), 'hr', 0],
        ]);
    }

    /** @param list<array{0:string,1:string,2:int}> $rows @return list<array{title:string,owner:string,day_offset:int}> */
    private static function rows(array $rows): array
    {
        return array_map(function ($r) { return ['title' => (string) $r[0], 'owner' => $r[1], 'day_offset' => $r[2]]; }, $rows);
    }
}

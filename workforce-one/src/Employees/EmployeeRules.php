<?php
namespace WorkforceOne\Employees;

if (!defined('ABSPATH')) exit;

/**
 * Validates adding or updating an employee on the wp-admin Employees page. The caller gathers the
 * facts from the database; this class decides. Pure: no WordPress calls.
 * Error codes are the ?employee_error= values.
 */
final class EmployeeRules
{
    /**
     * @param array{
     *   id?: int, name: string, domain: string, email_valid: bool, department_ok: bool,
     *   domain_taken: bool, user_taken: bool, user_ok?: bool, supervisor_id: int, supervisor_ok?: bool,
     *   title_missing?: bool, supervisors_supervisor?: int, supervisor_reports_to_employee?: bool, teams_in_department?: bool, manages_team_elsewhere?: bool
     * } $f
     */
    public static function check(array $f): ?string
    {
        $id = (int) ($f['id'] ?? 0);
        if (trim($f['name']) === '' || trim($f['domain']) === '' || empty($f['email_valid'])) return 'required';
        if (empty($f['department_ok'])) return 'department';
        if (!empty($f['title_missing'])) return 'title';
        if (!empty($f['domain_taken'])) return 'domain_taken';
        if (array_key_exists('user_ok', $f) && !$f['user_ok']) return 'user';
        if (!empty($f['user_taken'])) return 'user_taken';
        if ($f['supervisor_id']) {
            if ($id && $f['supervisor_id'] === $id) return 'self_supervisor';
            if (array_key_exists('supervisor_ok', $f) && !$f['supervisor_ok']) return 'supervisor';
            // Two people supervising each other, or (3.31.97) the new supervisor reports to this employee at any level.
            if ($id && ((int) ($f['supervisors_supervisor'] ?? 0) === $id || !empty($f['supervisor_reports_to_employee']))) return 'supervisor_loop';
        }
        if (array_key_exists('teams_in_department', $f) && !$f['teams_in_department']) return 'team_department';
        if (!empty($f['manages_team_elsewhere'])) return 'manages_team';
        return null;
    }

    public static function errorMessage(string $code): string
    {
        $messages = [
            'required' => 'Name, Domain Name and a valid Email Address are required.',
            'department' => 'Select an active Department.',
            'title' => 'A job title is required (Feature Configuration → Organization chart).',
            'domain_taken' => 'That Domain Name is already used by another employee.',
            'user' => 'Pick the WordPress user from the list.',
            'user_taken' => 'That WordPress user is already linked to another employee. Each user can be linked to one employee only.',
            'self_supervisor' => 'An employee cannot be their own supervisor.',
            'supervisor' => 'The selected supervisor is not an active employee. Pick the supervisor from the list.',
            'supervisor_loop' => 'Two employees cannot supervise each other, and nobody can be put under someone who reports to them.',
            'team_department' => 'Selected teams must belong to the employee\'s Department.',
            'manages_team' => 'This employee manages an active team in their current Department. Reassign that Team Manager first.',
            'not_found' => 'Employee not found.',
            'save' => 'The employee could not be saved. Please try again.',
            'changed' => 'Someone changed this employee, or their leaving, in the meantime. Nothing was saved. Look at them again, then try once more.',
            'teams' => 'Employee saved, but team membership could not be updated.',
            // The plan's limit (licensing, phase 5)
            'seat_limit' => 'Your plan\'s limit of active employees is reached. Archive an employee, or ask to upgrade the plan.',
            'busy' => 'Someone else is adding an employee right now. Try again.',
            'subscription' => 'Adding employees is paused while the subscription is in limited mode.',
            // The details for letters (HR letters HL2)
            'too_long' => 'The name in Arabic is too long (190 characters at most).',
            'bad_gender' => 'Gender must be male or female.',
            'bad_date' => 'The hiring date must be written as YYYY-MM-DD.',
            'future_date' => 'The hiring date is in the future.',
            // Employee accounts (3.31.200)
            'login_bad' => 'The login name must be 3 to 60 lowercase letters, digits, dots, dashes or underscores.',
            'login_taken' => 'That login name is taken. Try another.',
            'email_exists_unlinked' => 'This email belongs to an existing user on the site, not linked to any employee. Tick "Link the employee to the user who has this email" and add again, or use another email.',
            'email_user_taken' => 'The user with this email is linked to another employee. Use another email.',
            'email_operator' => 'This email is reserved for the support account. Use the employee\'s own email.',
            'password_weak' => 'The password is too weak: at least 12 characters.',
            'email_exists_list' => 'This email belongs to an existing user on the site. Link that user in the WordPress User field instead.',
            'user_missing' => 'The WordPress user linked to this employee no longer exists. Clear the WordPress User field and save, then send the invitation.',
            'not_invited' => 'This employee\'s WordPress user was not made by an invitation, so there is nothing to send.',
            'invite_accepted' => 'This employee has already set their password.',
            'invite_too_soon' => 'An invitation was sent less than a minute ago. Wait a little and try again.',
            'invite_daily_cap' => 'Five invitations were sent to this employee today. Try again tomorrow.',
        ];
        return $messages[$code] ?? 'The employee could not be saved.';
    }

    public static function noticeMessage(string $key): ?string
    {
        $messages = ['added' => 'Employee added.', 'updated' => 'Employee updated.', 'archived' => 'Employee archived.',
            // Employee accounts (3.31.200)
            'invite_sent' => 'The invitation was sent. The link works for 24 hours.',
            'linked_existing' => 'Employee added and linked to the existing user who has this email. Their password and role are unchanged.',
            'invite_failed' => 'The employee is saved, but the invitation email failed. Check that the site can send email, then press "Resend invitation".'];
        return $messages[$key] ?? null;
    }
}

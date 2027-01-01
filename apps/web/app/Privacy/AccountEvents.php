<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Country\Country;
use App\Identity\Account;

/** The own history of a patient: sign-ins, people, answers, downloads. */
final class AccountEvents
{
    /** @param  array<string, string>  $details */
    public function add(Account $account, string $action, array $details = []): void
    {
        AccountEvent::create(['account_id' => $account->id, 'action' => $action, 'details' => $details]);
    }

    /** @return list<array{id: int, text: string, action: string, at: string}> */
    public function latest(Account $account, int $lines): array
    {
        return array_values(AccountEvent::query()->where('account_id', $account->id)->orderByDesc('id')->limit($lines)->get()->map(fn (AccountEvent $e): array => [
            'id' => $e->id,
            'action' => $e->action,
            'text' => $this->say($e),
            'at' => $e->created_at->setTimezone(Country::zone())->format('j M Y, H:i'),
        ])->all());
    }

    /** One sentence, the same on website, app and download. */
    private function say(AccountEvent $e): string
    {
        $d = $e->details;

        return match ($e->action) {
            'sign_in' => "You signed in on {$d['where']}",
            'person_added' => "You added {$d['person']}",
            'person_changed' => "You corrected {$d['person']}",
            'consent' => "You said {$d['answer']} to \"{$d['question']}\" for {$d['person']}",
            'download' => 'You downloaded your data',
            'phone_ended' => "You signed out {$d['phone']}",
            'all_ended' => 'You signed out everywhere else',
            'package_bought' => "You bought visits ahead for {$d['person']} at {$d['centre']}",
            'visit_booked' => "You booked a visit for {$d['person']} at {$d['centre']}",
            'online_agreed' => "You said yes to an online visit for {$d['person']} at {$d['centre']}",
            'visit_moved' => "You moved a visit of {$d['person']} at {$d['centre']}",
            'visit_cancelled' => "You cancelled a visit of {$d['person']} at {$d['centre']}",
            'file_connected' => "You connected the file of {$d['person']} at {$d['centre']}",
            'record_added' => "You wrote down {$d['kind']} for {$d['person']}",
            'record_deleted' => "You deleted {$d['kind']}",
            'paper_added' => "You added a paper for {$d['person']}",
            'paper_deleted' => 'You deleted a paper',
            'door_wrong' => 'Somebody typed a wrong birth date',
            'share_code' => "You made a code to share the passport of {$d['person']}",
            'share_opened' => "{$d['by']}, {$d['centre']}, opened the passport of {$d['person']} with your code",
            'share_stopped' => "You stopped sharing the passport of {$d['person']}",
            'proof_yes' => "You said yes: {$d['centre']} may give papers about a claim to your medical aid",
            'proof_no' => "You said no: {$d['centre']} gives no papers about your health to your medical aid",
            'stay_form' => "You wrote what {$d['centre']} should know before a stay",
            'operation_answers' => "You answered the questions of {$d['centre']} before an operation",
            'operation_no' => "You told {$d['centre']} that you do not want an operation",
            'operation_again' => "You told {$d['centre']} that you prepare for the operation again",
            'stay_answer' => "You answered \"{$d['paper']}\" of {$d['centre']}: {$d['answer']}",
            'family_yes' => "You said yes: {$d['name']} may be told by {$d['centre']}",
            'family_no' => "You said no: {$d['name']} is not told by {$d['centre']} any more",
            'family_code' => "You made a new code for {$d['name']}, {$d['centre']}",
            'work_yes' => "You said yes: {$d['employer']} may see a paper about your work",
            'work_stop' => "You stopped it: {$d['employer']} cannot see your paper any more",
            'system_yes' => "You said yes: {$d['system']} may read about {$d['person']}",
            'system_stop' => "You stopped {$d['system']} for {$d['person']}",
            'share_no' => "You said no to {$d['centre']}, who asked for the passport",
            'card_made' => "You made an emergency card for {$d['person']}",
            'card_changed' => "You changed the emergency card of {$d['person']}",
            'card_number' => "You gave the emergency card of {$d['person']} a new number",
            'card_off' => "You deleted the emergency card of {$d['person']}",
            'card_opened' => "Somebody opened the emergency card of {$d['person']}",
            'door_code' => "A code from a centre opened the door for {$d['person']}",
            'home_given' => "You gave {$d['helper']} a list to help {$d['person']} at home",
            'home_changed' => "You changed the list of {$d['helper']}",
            'home_yes' => "{$d['helper']} said yes to helping at home",
            'home_no' => "{$d['helper']} said no to helping at home",
            'home_looked' => "{$d['helper']} looked at the list",
            'home_stopped' => "You closed the list of {$d['helper']}",
            'home_left' => "{$d['helper']} does not help at home any more",
            'email_added' => 'An email address was added for the sign-in', 'email_removed' => 'The email address was taken out',
            'password_chosen' => 'A new password was chosen', 'password_released' => "{$d['person']} said that you may choose a new password",
            'passkey_added' => "Fingerprint or face was added: {$d['phone']}", 'passkey_removed' => 'A fingerprint or face was taken out',
            'leave_asked' => 'You asked us to delete the account',
            'leave_stopped' => 'You kept the account',
            'new_owner_asked' => 'Somebody said that this number is theirs now',
            'new_owner_stopped' => 'It was stopped, because you used your pages',
            'new_owner_started' => 'The number went to a new owner',
            default => $e->action,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Messages;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Prices\Money;
use Illuminate\Support\Str;

/** Own texts of the current centre. They go by SMS. WhatsApp only sends texts that Meta approved. */
final readonly class OwnTexts
{
    /** With the blanks filled in. Longer costs a second or third SMS each time. */
    public const int LONGEST = 200;

    public function __construct(private Templates $templates, private PrivateWords $words, private Looks $looks, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $own = MessageText::query()->get()->keyBy('template');
        $sent = CentreMessage::query()->toBase()->where('created_at', '>=', now()->subDays(30))->selectRaw('template, count(*) as n')->groupBy('template')->pluck('n', 'template');

        return [
            'texts' => array_map(fn (array $t): array => [
                'key' => $t['key'], 'title' => $t['title'], 'standard' => $t['text'], 'own' => $own[$t['key']]->text ?? null,
                'blanks' => $this->templates->blanks($t['key']), 'sent' => (int) ($sent[$t['key']] ?? 0),
            ], $this->templates->own()),
            'samples' => $this->samples($centre), 'longest' => self::LONGEST,
        ];
    }

    /** @return ?string What is wrong, or null when the text can be used */
    public function problem(string $key, string $text, Centre $centre): ?string
    {
        preg_match_all('/\{(\w+)\}/', $text, $used);
        $needed = $this->templates->blanks($key);
        $samples = $this->samples($centre);

        foreach ($needed as $blank) {
            $times = count(array_keys($used[1], $blank, true));

            if ($times !== 1) {
                return $times === 0 ? "Put {{$blank}} into the text. The patient needs it." : "{{$blank}} stands there twice. Take one out.";
            }
        }

        $words = (string) preg_replace('/\{\w+\}/', '', $text);

        if (array_diff($used[1], $needed) !== [] || preg_match('/[{}]/', $words) === 1) {
            return 'Use only the blanks that are shown for this text.';
        }

        if (preg_match('~://|\bwww\.|\b[a-z0-9-]+\.(?:com?|org|net|za|africa|io|ly|me|info|biz|link|site)\b~i', $words) === 1) {
            return 'Do not type a web address. People should only open the link that we put in.';
        }

        if (($found = $this->words->in($words)) !== null) {
            return "\"{$found}\" can tell others why the patient comes to you. Take it out.";
        }

        $length = mb_strlen($this->fill($text, $samples));

        return $length > self::LONGEST ? 'The text is too long: '.$length.' letters with the blanks filled in. '.self::LONGEST.' is the most.' : null;
    }

    public function save(string $key, string $text, StaffMember $by): void
    {
        $title = $this->templates->get($key)['title'];

        if ($text === $this->templates->get($key)['text']) {
            $this->standard($key, $by);

            return;
        }

        MessageText::query()->updateOrCreate(['template' => $key], ['text' => $text]);
        $this->log->centre($by, 'text.saved', ['title' => $title]);
    }

    public function standard(string $key, StaffMember $by): void
    {
        if (MessageText::query()->where('template', $key)->delete() > 0) {
            $this->log->centre($by, 'text.standard', ['title' => $this->templates->get($key)['title']]);
        }
    }

    /** One line, one space between words. */
    public static function clean(string $text): string
    {
        return Str::squish((string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', $text));
    }

    /** @return array<string, string> */
    private function samples(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $day = $country->today()->addDays(6);

        return [
            'centre' => $this->looks->of($centre)->messageName(), 'day' => $day->format('D j M'), 'time' => '09:30', 'number' => '1024',
            'total' => Money::text(56_000, $country->sign), 'open' => Money::text(36_000, $country->sign), 'link' => route('pay', str_repeat('x', 24)),
        ];
    }

    /** @param  array<string, string>  $values */
    private function fill(string $text, array $values): string
    {
        return strtr($text, array_combine(array_map(fn (string $b): string => "{{$b}}", array_keys($values)), $values));
    }
}

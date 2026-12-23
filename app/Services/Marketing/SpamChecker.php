<?php

namespace App\Services\Marketing;

use App\Services\Webmail\HtmlCleaner;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Looks at an email's subject and text the way spam filters do and gives the
 * chance (in %) that it lands in spam, with what raises it and how to fix it.
 *
 * Only the content is checked. Where an email really lands also depends on the
 * sending domain (SPF, DKIM, DMARC), its reputation and how many are sent.
 */
class SpamChecker
{
    /**
     * Words and phrases spam filters count against an email, with their weight.
     *
     * @var array<string, int>
     */
    private const PHRASES = [
        'this is not spam' => 14, 'not junk' => 10, 'you have been selected' => 12, 'verify your account' => 12,
        'account suspended' => 12, 'congratulations' => 8, 'winner' => 10, 'you won' => 10, 'lottery' => 12,
        'claim your' => 9, 'prize' => 6, 'cash bonus' => 10, 'make money' => 10, 'earn money' => 10, 'extra income' => 10,
        'get rich' => 12, 'work from home' => 9, 'double your' => 10, 'million dollars' => 12, 'investment opportunity' => 9,
        'risk-free' => 9, 'risk free' => 9, 'no risk' => 7, '100% free' => 12, 'free gift' => 9, 'free trial' => 5,
        'free access' => 6, 'sign up free' => 7, 'free' => 3, 'guaranteed' => 7, 'guarantee' => 6, 'satisfaction guaranteed' => 9,
        'no obligation' => 7, 'no cost' => 7, 'no fees' => 6, 'no credit check' => 12, 'lowest price' => 7, 'best price' => 5,
        'cheap' => 5, 'discount' => 3, 'save big' => 7, 'incredible deal' => 7, 'special promotion' => 7, 'limited time' => 8,
        'once in a lifetime' => 9, 'while supplies last' => 8, 'act now' => 10, 'urgent' => 6, 'immediately' => 3,
        'expires today' => 7, 'order now' => 8, 'buy now' => 8, 'call now' => 7, 'apply now' => 6, 'click here' => 7,
        'click below' => 6, 'dear friend' => 7, "don't delete" => 9, 'do not delete' => 9, 'miracle' => 9, 'weight loss' => 9,
        'viagra' => 15, 'casino' => 12, 'xxx' => 12, 'adult' => 6, 'credit card' => 5, 'wire transfer' => 9, 'bank account' => 6,
        'loan' => 4, 'mortgage' => 4, 'refinance' => 6, 'debt' => 4, 'cash' => 4, '$$$' => 12, '100%' => 5, 'amazing' => 2,
        'instant' => 3, 'cheap backlinks' => 10, 'buy backlinks' => 10,
    ];

    /** Short words in capitals that are normal (not shouting). */
    private const ACRONYMS = ['SEO', 'HTML', 'HTTP', 'HTTPS', 'URL', 'PDF', 'USA', 'UK', 'UAE', 'CEO', 'CTO', 'API', 'FAQ', 'SaaS', 'B2B', 'B2C', 'PPC', 'SERP', 'CMS', 'ROI', 'KPI', 'CPC', 'CPM', 'AI'];

    /** Link shorteners hide where a link goes; filters distrust them. */
    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 'goo.gl', 't.co', 'ow.ly', 'is.gd', 'buff.ly', 'rebrand.ly', 'cutt.ly', 'shorturl.at', 'rb.gy', 'tiny.cc', 'bl.ink', 's.id'];

    public function __construct(private readonly HtmlCleaner $cleaner) {}

    /**
     * @return array{chance: int, level: string, label: string, issues: list<array{points: int, title: string, fix: string}>, good: list<string>}
     */
    public function check(string $subject, string $html): array
    {
        $issues = [];
        $good = [];
        $personal = preg_match('/\{\{\s*\w+\s*\}\}/', $subject.' '.$html) === 1;

        // Placeholders become a neutral word: their content is not known yet.
        $subject = trim(preg_replace('/\{\{\s*\w+\s*\}\}/', 'Sample', $subject) ?? $subject);
        $html = $this->cleaner->clean(preg_replace('/\{\{\s*\w+\s*\}\}/', 'Sample', $html) ?? $html);

        $this->subject($subject, $issues);
        $text = $this->body($html, $issues, $good);
        $phraseIssues = $this->phrases($subject, $text);
        array_push($issues, ...$phraseIssues);

        if ($personal) {
            $good[] = 'Uses placeholders, so each email is personal (filters like that).';
        } else {
            $issues[] = ['points' => 6, 'title' => 'Not personal', 'fix' => 'Add a placeholder such as {{name}} or {{domain}}: the same text sent to many people looks like bulk mail.'];
        }
        if ($phraseIssues === []) {
            $good[] = 'No typical spam words.';
        }
        $good[] = 'Campaign emails get an unsubscribe link automatically.';

        usort($issues, fn ($a, $b) => $b['points'] <=> $a['points']);
        $points = array_sum(array_column($issues, 'points'));

        // More problems add up, but the chance never reaches 100% (or 0%).
        $chance = (int) max(2, min(98, round(100 * (1 - exp(-$points / 45)))));
        [$level, $label] = match (true) {
            $chance < 25 => ['low', 'Low chance of spam'],
            $chance < 55 => ['medium', 'Some risk of spam'],
            default => ['high', 'High chance of spam'],
        };

        return ['chance' => $chance, 'level' => $level, 'label' => $label, 'issues' => $issues, 'good' => $good];
    }

    /**
     * @param  list<array{points: int, title: string, fix: string}>  $issues
     */
    private function subject(string $subject, array &$issues): void
    {
        if ($subject === '') {
            $issues[] = ['points' => 10, 'title' => 'No subject', 'fix' => 'Write a short subject: emails without one look suspicious.'];

            return;
        }

        if (mb_strlen($subject) > 70) {
            $issues[] = ['points' => 5, 'title' => 'Long subject', 'fix' => 'Keep the subject under about 60 characters.'];
        }

        $letters = preg_replace('/[^\p{L}]/u', '', $subject) ?? '';
        $upper = preg_replace('/[^\p{Lu}]/u', '', $subject) ?? '';
        if (mb_strlen($letters) >= 6 && mb_strlen($upper) / mb_strlen($letters) > 0.5) {
            $issues[] = ['points' => 18, 'title' => 'Subject in capital letters', 'fix' => 'Write the subject in normal letters: capitals read as shouting and are a strong spam sign.'];
        } elseif (($caps = $this->shouting($subject)) > 0) {
            $issues[] = ['points' => min(10, 5 * $caps), 'title' => 'Words in capitals in the subject', 'fix' => 'Write words like that in normal letters.'];
        }

        $exclamations = substr_count($subject, '!');
        if ($exclamations > 0) {
            $issues[] = ['points' => $exclamations > 1 ? 12 : 5, 'title' => 'Exclamation mark in the subject', 'fix' => 'Leave out "!" in the subject; a calm subject looks personal.'];
        }
        if (substr_count($subject, '?') > 1) {
            $issues[] = ['points' => 5, 'title' => 'Several question marks in the subject', 'fix' => 'Use at most one "?".'];
        }
        if (preg_match('/[$€£₹]|\d\s?%/u', $subject)) {
            $issues[] = ['points' => 8, 'title' => 'Money or % in the subject', 'fix' => 'Prices and percentages in the subject look like an advert; put them in the text.'];
        }
        if (preg_match('/^\s*(re|fwd?)\s*:/i', $subject)) {
            $issues[] = ['points' => 10, 'title' => 'Subject starts with "Re:" or "Fwd:"', 'fix' => 'A new email that pretends to be an answer is a spam trick. (Follow-ups get "Re:" by themselves.)'];
        }
        $emoji = preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $subject);
        if ($emoji > 0) {
            $issues[] = ['points' => $emoji > 1 ? 6 : 2, 'title' => 'Emoji in the subject', 'fix' => 'Business emails do better without emoji in the subject.'];
        }
    }

    /**
     * @param  list<array{points: int, title: string, fix: string}>  $issues
     * @param  list<string>  $good
     * @return string the visible text
     */
    private function body(string $html, array &$issues, array &$good): string
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        $text = preg_replace('#</(p|div|h[1-6]|li|tr|blockquote)>|<br\s*/?>#i', "\n", $html) ?? $html;
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($words);

        if ($count < 15) {
            $issues[] = ['points' => 10, 'title' => 'Very short text', 'fix' => 'Write a few real sentences (at least 30–40 words): very short emails with a link look like spam.'];
        } elseif ($count > 400) {
            $issues[] = ['points' => 6, 'title' => 'Long text', 'fix' => 'Outreach emails work best at 50–200 words.'];
        } else {
            $good[] = "Good length ({$count} words).";
        }

        $caps = $this->shouting($text);
        if ($count > 0 && $caps / $count > 0.1) {
            $issues[] = ['points' => 12, 'title' => 'Many words in capitals', 'fix' => 'Write in normal letters; capitals read as shouting.'];
        } elseif ($caps >= 3) {
            $issues[] = ['points' => 4, 'title' => 'Some words in capitals', 'fix' => 'Write those words in normal letters.'];
        }

        $exclamations = substr_count($text, '!');
        if ($exclamations > 8) {
            $issues[] = ['points' => 12, 'title' => 'Too many exclamation marks', 'fix' => "The text has {$exclamations} \"!\". Use one or two at most."];
        } elseif ($exclamations > 3) {
            $issues[] = ['points' => 6, 'title' => 'Many exclamation marks', 'fix' => "The text has {$exclamations} \"!\". Use one or two at most."];
        }

        if (preg_match_all('/[$€£₹]\s?\d|\d\s?(usd|dollars?)\b/iu', $text) >= 2) {
            $issues[] = ['points' => 5, 'title' => 'Several prices in the text', 'fix' => 'Mention a price once, if at all; many prices look like an advert.'];
        }

        $this->links($xpath, $count, $issues, $good);

        $images = $xpath->query('//img')->length;
        if ($images > 0 && $count < 60) {
            $issues[] = ['points' => 15, 'title' => 'Mostly pictures, little text', 'fix' => 'Spam filters cannot read pictures. Write the message as text; use at most one small picture.'];
        }

        $hidden = 0;
        $loud = 0;
        foreach ($xpath->query('//*[@style]') as $element) {
            /** @var DOMElement $element */
            $style = strtolower(str_replace(' ', '', $element->getAttribute('style')));
            if (preg_match('/display:none|visibility:hidden|font-size:[01](px|pt)?(;|$)|color:(#fff\b|#ffffff|white|rgb\(255,255,255\))/', $style)) {
                $hidden++;
            }
            if (preg_match('/color:(#f00\b|#ff0000|red|rgb\(2[0-9]{2},0,0\))|background-color:|font-size:(x-large|xx-large|[3-9]\d(px|pt))/', $style)) {
                $loud++;
            }
        }
        if ($hidden > 0) {
            $issues[] = ['points' => 18, 'title' => 'Hidden or white text', 'fix' => 'Remove text that readers cannot see (white, tiny or hidden): filters treat it as a trick.'];
        }
        if ($loud > 3) {
            $issues[] = ['points' => 5, 'title' => 'Lots of colours or big letters', 'fix' => 'Keep the email plain, like a normal letter: little colour, normal size.'];
        }

        return $text;
    }

    /**
     * @param  list<array{points: int, title: string, fix: string}>  $issues
     * @param  list<string>  $good
     */
    private function links(DOMXPath $xpath, int $words, array &$issues, array &$good): void
    {
        $links = [];
        foreach ($xpath->query('//a[@href]') as $a) {
            /** @var DOMElement $a */
            $links[] = ['href' => trim($a->getAttribute('href')), 'text' => trim($a->textContent)];
        }
        $web = array_values(array_filter($links, fn ($l) => preg_match('#^https?://#i', $l['href'])));
        $count = count($web);

        if ($count === 0) {
            $good[] = 'No links (the safest for a first email).';

            return;
        }
        if ($count > 6) {
            $issues[] = ['points' => 14, 'title' => "Many links ({$count})", 'fix' => 'Use one or two links at most.'];
        } elseif ($count > 3) {
            $issues[] = ['points' => 6, 'title' => "Several links ({$count})", 'fix' => 'Use one or two links at most.'];
        } elseif ($words > 0 && $words / $count < 15) {
            $issues[] = ['points' => 6, 'title' => 'Links with little text around them', 'fix' => 'Write more text, or use fewer links.'];
        } else {
            $good[] = $count === 1 ? 'Only one link.' : "Only {$count} links.";
        }

        $short = $ip = $plain = $mismatch = $clickHere = 0;
        foreach ($web as $link) {
            $host = strtolower((string) parse_url($link['href'], PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            if (in_array($host, self::SHORTENERS, true)) {
                $short++;
            }
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $ip++;
            }
            if (str_starts_with(strtolower($link['href']), 'http://')) {
                $plain++;
            }
            // The text shows one address, the link goes to another.
            if (preg_match('#^(https?://)?(www\.)?([a-z0-9.-]+\.[a-z]{2,})#i', $link['text'], $m)) {
                $shown = strtolower($m[3]);
                if ($host !== '' && $shown !== $host && ! str_ends_with($host, '.'.$shown) && ! str_ends_with($shown, '.'.$host)) {
                    $mismatch++;
                }
            }
            if (preg_match('/^(click here|here|click)$/i', $link['text'])) {
                $clickHere++;
            }
        }

        if ($short > 0) {
            $issues[] = ['points' => 15, 'title' => 'Short link (bit.ly or similar)', 'fix' => 'Use the full address of the page: shortened links hide where they go and are often blocked.'];
        }
        if ($ip > 0) {
            $issues[] = ['points' => 20, 'title' => 'Link to an IP address', 'fix' => 'Link to a domain name, not to numbers like 1.2.3.4.'];
        }
        if ($mismatch > 0) {
            $issues[] = ['points' => 15, 'title' => 'Link text shows a different address', 'fix' => 'The shown address and the real link should be the same site: anything else looks like phishing.'];
        }
        if ($plain > 0) {
            $issues[] = ['points' => 3, 'title' => 'Link without https', 'fix' => 'Use https:// links.'];
        }
        if ($clickHere > 0) {
            $issues[] = ['points' => 5, 'title' => 'Link that says "click here"', 'fix' => 'Link a few words that say what the page is, e.g. "my article about SEO".'];
        }
    }

    /**
     * @return list<array{points: int, title: string, fix: string}>
     */
    private function phrases(string $subject, string $text): array
    {
        $found = [];
        $points = 0;
        $haystack = ' '.mb_strtolower($subject.' '.$subject.' '.$text).' '; // words in the subject count double

        $phrases = self::PHRASES;
        uksort($phrases, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // "100% free" before "free"
        foreach ($phrases as $phrase => $weight) {
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/u';
            $hits = preg_match_all($pattern, $haystack);
            if ($hits > 0) {
                $found[] = $phrase;
                $points += $weight * min(2, $hits);
                $haystack = preg_replace($pattern, ' ', $haystack) ?? $haystack;
            }
        }

        if ($found === []) {
            return [];
        }

        $list = implode(', ', array_map(fn ($p) => '"'.$p.'"', array_slice($found, 0, 8)));

        return [[
            'points' => min(45, $points),
            'title' => 'Spam words: '.$list,
            'fix' => 'Say the same thing in plain words, or leave these out. Each one makes filters more suspicious.',
        ]];
    }

    /** Words of 4+ letters written in capitals (not known abbreviations). */
    private function shouting(string $text): int
    {
        preg_match_all('/\b[\p{Lu}]{4,}\b/u', $text, $m);

        return count(array_filter($m[0], fn ($w) => ! in_array($w, self::ACRONYMS, true)));
    }
}

<?php

declare(strict_types=1);

namespace Pushery\VisualFeedback\Privacy;

/**
 * The spellings of an address that name one mailbox.
 *
 * A domain such as `bücher.de` is also written `xn--bcher-kva.de`. Which of the two a report carries is up to what
 * sent it: Chrome and Edge rewrite the domain of a field of type email into the ASCII form, Firefox sends it as typed.
 * An erasure names one of them and means the mailbox.
 *
 * Only the domain has more than one spelling. The part in front of the last `@` is folded to lower case and never
 * rewritten, so `josé@` stays another mailbox than `jose@`. The conversion is the non-transitional one, which keeps
 * `ß` apart from `ss`: `straße.de` and `strasse.de` are two domains. A domain that converts to none is compared as it
 * is written, without case.
 *
 * @internal
 */
final class AddressSpellings
{
    /**
     * The address in lower case, and with its domain in ASCII and in its own letters where the domain converts.
     *
     * @return non-empty-list<string>
     */
    public static function of(string $address): array
    {
        [$mailbox, $domain] = self::parts($address);
        $spellings = [$mailbox.$domain];
        $ascii = self::inAscii($domain);

        if ($ascii !== null) {
            $spellings[] = $mailbox.$ascii;
            $letters = idn_to_utf8($ascii, IDNA_NONTRANSITIONAL_TO_UNICODE);

            if (is_string($letters)) {
                $spellings[] = $mailbox.$letters;
            }
        }

        return array_values(array_unique($spellings));
    }

    /** Whether two addresses name one mailbox: the same name, at the same domain however it is written. */
    public static function sameMailbox(string $first, string $second): bool
    {
        return self::mailbox($first) === self::mailbox($second);
    }

    /** The one form two spellings of a mailbox share. */
    private static function mailbox(string $address): string
    {
        [$mailbox, $domain] = self::parts($address);

        return $mailbox.(self::inAscii($domain) ?? $domain);
    }

    /**
     * The folded address, split at its last `@`: the part up to and with it, and the domain behind it. An address
     * without one has no domain.
     *
     * @return array{string, string}
     */
    private static function parts(string $address): array
    {
        $folded = mb_strtolower(trim($address));
        $at = strrpos($folded, '@');

        return $at === false ? [$folded, ''] : [substr($folded, 0, $at + 1), substr($folded, $at + 1)];
    }

    /** The domain in ASCII, or null where it converts to none. An empty one is not asked: PHP throws on it. */
    private static function inAscii(string $domain): ?string
    {
        if ($domain === '') {
            return null;
        }

        $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII);

        return is_string($ascii) ? $ascii : null;
    }
}

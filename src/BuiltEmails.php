<?php

namespace Typefoundry\LetterpressLaravel;

use Illuminate\Mail\Events\MessageSending;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Syntax\DataEscaper;

/**
 * The last e-mails built for the Mailer, by their HTML. Laravel asks a view for the HTML only: the text version is given
 * to the message right before it is sent, and the <title> too: the subject is not known when the view is rendered. A text of the Mailable itself (text: 'emails.order-text') stays.
 */
final class BuiltEmails
{
    /** The e-mails rendered and not sent (a preview) are not kept for ever */
    private const LIMIT = 20;

    /** The <title> of an e-mail whose subject is not known yet */
    private const SUBJECT = 'letterpress-subject';

    /** @var array<string, RenderedEmail> by the hash of the HTML the Mailer has */
    private array $emails = [];

    /** The last one built */
    private ?RenderedEmail $last = null;

    /** The theme the next e-mails are built in, over their own one: the preview */
    private ?string $theme = null;

    /** The subject of the next e-mails, for their <title>: the preview */
    private ?string $subject = null;

    public function subject(): string
    {
        return $this->subject ?? self::SUBJECT;
    }

    public function theme(): ?string
    {
        return $this->theme;
    }

    /**
     * @return string the HTML for the Mailer, without a <title> that waits for the subject
     */
    public function remember(RenderedEmail $email): string
    {
        $this->last = $email;
        $html = str_replace(self::title(self::SUBJECT), '', $email->html);
        $key = 'h'.hash('xxh128', $html);
        unset($this->emails[$key]);
        $this->emails = \array_slice([...$this->emails, $key => $email], -self::LIMIT);

        return $html;
    }

    /**
     * The whole e-mail of an HTML; null: not built by Letterpress.
     */
    public function of(string $html): ?RenderedEmail
    {
        return $this->emails['h'.hash('xxh128', $html)] ?? null;
    }

    /**
     * The e-mail built by $render, whatever the Mailer did to its HTML after (the images embedded); null: none was.
     *
     * @param callable(): mixed $render
     * @param string|null       $theme   over the one of the e-mail
     * @param string|null       $subject for the <title>
     */
    public function during(callable $render, ?string $theme = null, ?string $subject = null): ?RenderedEmail
    {
        $this->last = null;
        $this->theme = $theme;
        $this->subject = $subject;
        try {
            $render();

            return $this->last();
        } finally {
            $this->last = null;
            $this->theme = null;
            $this->subject = null;
        }
    }

    private function last(): ?RenderedEmail
    {
        return $this->last;
    }

    public function handle(MessageSending $event): void
    {
        $message = $event->message;
        $html = $message->getHtmlBody();
        $email = \is_string($html) ? $this->of($html) : null;
        if (null === $email) {
            return;
        }
        if (null === $message->getTextBody() && '' !== $email->text) {
            $message->text($email->text);
        }
        $subject = (string) $message->getSubject();
        if ('' !== $subject && str_contains($email->html, self::title(self::SUBJECT))) {
            $message->html(str_replace(self::title(self::SUBJECT), self::title(self::escape($subject, $email)), $email->html));
        }
    }

    private static function title(string $html): string
    {
        return '<title>'.$html.'</title>';
    }

    /**
     * As {{ }} does in the view: a customer named {{Name}} is no substitution of the mail service.
     */
    private static function escape(string $subject, RenderedEmail $email): string
    {
        $escaper = new DataEscaper();
        $escaper->begin($email->syntax);

        return DataEscaper::markersToHtml((string) $escaper->escapeHtml($subject));
    }
}

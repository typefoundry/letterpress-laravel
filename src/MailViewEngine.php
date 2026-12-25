<?php

namespace Typefoundry\LetterpressLaravel;

use Illuminate\Contracts\View\Engine;
use Illuminate\Mail\Message;
use Typefoundry\Letterpress\Blade\BladeTemplates;
use Typefoundry\Letterpress\Blade\EmailRenderer;

/**
 * The Blade engine of the application: a view the Mailer renders whose template is an e-mail of Letterpress (it starts
 * with <Html> or with a component that does) is built by it, the others by the engine as before.
 *
 * @internal
 *
 * @mixin \Illuminate\View\Engines\CompilerEngine
 */
final readonly class MailViewEngine implements Engine
{
    /** The variables of the views of the application: the e-mails have their own */
    private const VIEW_VARIABLES = ['__env', '__data', '__path'];

    /**
     * @param \Closure(): EmailRenderer  $renderer  made when the first e-mail is sent
     * @param \Closure(): BladeTemplates $templates
     */
    public function __construct(
        private Engine $inner,
        private \Closure $renderer,
        private \Closure $templates,
        private BuiltEmails $built,
    ) {
    }

    /**
     * @param string               $path
     * @param array<string, mixed> $data
     */
    public function get($path, array $data = []): string
    {
        // The Mailer gives $message to the views of its mails; the views of the pages are not looked into
        if (!($data['message'] ?? null) instanceof Message || !($this->templates)()->isEmail($path)) {
            return $this->inner->get($path, $data);
        }
        $email = ($this->renderer)()->renderFile($path, array_diff_key($data, array_flip(self::VIEW_VARIABLES)), theme: $this->built->theme(), subject: $this->built->subject());

        return $this->built->remember($email);
    }

    /**
     * What the engine of the application has more: getCompiler(), forgetCompiledOrNotExpired().
     *
     * @param array<mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->inner->{$method}(...$arguments);
    }
}

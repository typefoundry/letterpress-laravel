<?php

namespace Typefoundry\LetterpressLaravel\Tests;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;
use Orchestra\Testbench\TestCase;
use Symfony\Component\Mime\Email;
use Typefoundry\Letterpress\Blade\EmailRenderer;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;
use Typefoundry\LetterpressLaravel\LetterpressServiceProvider;
use Typefoundry\LetterpressLaravel\Tests\Fixtures\OrderEmail;
use Typefoundry\LetterpressLaravel\Tests\Fixtures\Price;

final class LetterpressServiceProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [LetterpressServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.from', ['address' => 'shop@example.com', 'name' => 'Shop']);
        $app['config']->set('view.paths', [__DIR__.'/views']);
        $app['config']->set('letterpress.components', [Price::class]);
    }

    public function testAMailableOfAnEmailIsBuiltWithItsText(): void
    {
        Mail::to('ann@example.com')->send($this->mailable(new Content(view: 'emails.order', with: $this->data())));

        $message = $this->sent();
        self::assertStringContainsString('<!DOCTYPE html PUBLIC', (string) $message->getHtmlBody());
        self::assertStringContainsString('letter-spacing: 1px', (string) $message->getHtmlBody());
        self::assertStringContainsString('<title>Order</title>', (string) $message->getHtmlBody());
        self::assertStringContainsString('Thank you, Ann!', (string) $message->getTextBody());
        self::assertStringContainsString('https://example.com/orders', (string) $message->getTextBody());
    }

    public function testTheTitleIsTheSubject(): void
    {
        $source = '<Html syntax="simple">%s<Body><Container><Text>[[Name]]</Text></Container></Body></Html>';
        $directory = sys_get_temp_dir().'/letterpress-laravel-title';
        @mkdir($directory);
        file_put_contents($directory.'/none.blade.php', \sprintf($source, ''));
        file_put_contents($directory.'/own.blade.php', \sprintf($source, '<Head title="Own" />'));
        view()->addNamespace('titles', $directory);

        Mail::send('titles::none', [], static fn (Message $message) => $message->to('ann@example.com')->subject('Tom & {{Name}}'));
        $html = (string) $this->sent()->getHtmlBody();
        self::assertStringContainsString('<title>Tom &amp; &#123;&#123;Name', $html);
        self::assertStringContainsString('{{Name}}', $html);
        self::assertSame(1, substr_count($html, '<title>'));
        self::assertStringContainsString('{{Name}}', (string) $this->sent()->getTextBody());

        Mail::send('titles::own', [], static fn (Message $message) => $message->to('ann@example.com')->subject('Order'));
        self::assertStringContainsString('<title>Own</title>', (string) $this->sent()->getHtmlBody());

        // Not sent, the subject is not known: no title rather than a wrong one
        self::assertStringNotContainsString('letterpress-subject', $this->mailable(new Content(view: 'titles::none'))->render());
    }

    public function testATextOfTheMailableStays(): void
    {
        Mail::to('ann@example.com')->send($this->mailable(new Content(view: 'emails.order', text: 'plain', with: $this->data())));

        self::assertSame('Own text of Ann', trim((string) $this->sent()->getTextBody()));
    }

    public function testAnotherMailIsLeft(): void
    {
        Mail::to('ann@example.com')->send($this->mailable(new Content(view: 'plain', with: $this->data())));

        $message = $this->sent();
        self::assertSame('Own text of Ann', trim((string) $message->getHtmlBody()));
        self::assertNull($message->getTextBody());
    }

    public function testANotification(): void
    {
        $data = $this->data();
        (new AnonymousNotifiable())->route('mail', 'ann@example.com')->notifyNow(new class($data) extends Notification {
            /** @param array<string, mixed> $data */
            public function __construct(private readonly array $data)
            {
            }

            /** @return list<string> */
            public function via(): array
            {
                return ['mail'];
            }

            public function toMail(): MailMessage
            {
                return (new MailMessage())->subject('Order')->view('emails.order', $this->data);
            }
        });

        self::assertStringContainsString('<title>Order</title>', (string) $this->sent()->getHtmlBody());
        self::assertStringContainsString('letter-spacing: 1px', (string) $this->sent()->getHtmlBody());
        self::assertStringContainsString('Thank you, Ann!', (string) $this->sent()->getTextBody());
    }

    public function testAMailableIsPreviewedInTheBrowser(): void
    {
        self::assertStringContainsString('letter-spacing: 1px', $this->mailable(new Content(view: 'emails.order', with: $this->data()))->render());
    }

    public function testTheRendererIsAServiceWithTheDirectivesOfTheApplication(): void
    {
        Blade::directive('shout', static fn (string $text): string => "<?php echo strtoupper($text); ?>");
        Blade::if('vip', static fn (string $name): bool => 'Ann' === $name);
        $renderer = $this->app?->make(EmailRenderer::class);
        self::assertInstanceOf(EmailRenderer::class, $renderer);

        self::assertStringContainsString('Order of Ann', $renderer->render(new OrderEmail('Ann', [])));
        $html = $renderer->renderString('<Html><Body><Container><Text>@shout("hi") @vip("Ann") {{ __("welcome") }} @include("plain", ["customer" => "Bob"]) @endvip</Text></Container></Body></Html>')->html;
        self::assertMatchesRegularExpression('/HI\s+welcome\s+Own text of Bob/', $html);
    }

    public function testTheViewsOfTheApplicationAreCompiledAsBefore(): void
    {
        // artisan view:cache compiles the templates of the e-mails too
        $this->artisan('view:cache')->assertSuccessful();
        $this->artisan('view:clear')->assertSuccessful();
        self::assertSame('Own text of Ann', trim(view('plain', ['customer' => 'Ann'])->render()));
    }

    public function testTheThemesOfTheConfiguration(): void
    {
        $this->app?->make('config')->set([
            'letterpress.theme' => __DIR__.'/css/email.css',
            'letterpress.themes' => ['promo' => __DIR__.'/css/promo.css'],
            'letterpress.variants' => ['Button' => ['wide' => ['width' => 'full']]],
        ]);
        $renderer = $this->app?->make(EmailRenderer::class);
        self::assertInstanceOf(EmailRenderer::class, $renderer);
        $email = '<Html%s><Body><Container class="sheet"><Button wide href="https://example.com">Go</Button></Container></Body></Html>';

        $html = $renderer->renderString(\sprintf($email, ''))->html;
        self::assertStringContainsString('#112233', $html);
        self::assertStringContainsString('padding: 33px', $html);
        self::assertStringContainsString('width: 100%', $html);

        // Its own color, the class of the theme it imports
        $html = $renderer->renderString(\sprintf($email, ' theme="promo"'))->html;
        self::assertStringContainsString('#445566', $html);
        self::assertStringNotContainsString('#112233', $html);
        self::assertStringContainsString('padding: 33px', $html);
    }

    public function testTheViewsOfAPackage(): void
    {
        view()->addNamespace('shop', __DIR__.'/views/emails');
        $renderer = $this->app?->make(EmailRenderer::class);
        self::assertInstanceOf(EmailRenderer::class, $renderer);

        self::assertStringContainsString('Ann', $renderer->render('shop::order', $this->data()));
    }

    public function testTheCacheAndTailwindOfTheConfiguration(): void
    {
        $this->app?->make('config')->set(['cache.default' => 'array', 'letterpress.cache' => true, 'letterpress.tailwind' => true]);
        $renderer = $this->app?->make(EmailRenderer::class);
        self::assertInstanceOf(EmailRenderer::class, $renderer);

        $source = '<Html syntax="simple"><Body><Container><Text class="text-[#ea580c]">[[Name]]</Text></Container></Body></Html>';
        $first = $renderer->renderString($source);
        $second = $renderer->renderString($source);
        self::assertStringContainsString('color: #ea580c', $first->html);
        self::assertStringContainsString('{{Name}}', $first->html);
        self::assertSame($first->html, $second->html);
        self::assertArrayHasKey(RenderProfile::STEP_CACHE, $second->profile->steps ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $email = new OrderEmail('Ann', [['Case', 1500]]);

        return ['customer' => 'Ann', 'items' => $email->items, 'email' => $email];
    }

    private function mailable(Content $content): Mailable
    {
        return new class($content) extends Mailable {
            public function __construct(private readonly Content $body)
            {
            }

            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Order');
            }

            public function content(): Content
            {
                return $this->body;
            }
        };
    }

    private function sent(): Email
    {
        $mailer = Mail::mailer();
        self::assertInstanceOf(\Illuminate\Mail\Mailer::class, $mailer);
        $transport = $mailer->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $message = $transport->messages()->last()?->getOriginalMessage();
        self::assertInstanceOf(Email::class, $message);

        return $message;
    }
}

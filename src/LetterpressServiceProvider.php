<?php

namespace Typefoundry\LetterpressLaravel;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Psr\Log\LoggerInterface;
use Typefoundry\Letterpress\Blade\BladeTemplates;
use Typefoundry\Letterpress\Blade\EmailRenderer;
use Typefoundry\Letterpress\Blade\EmailRendererBuilder;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\ThemeCss;

/**
 * Laravel: EmailRenderer as a service with config/letterpress.php, and the Mailables, Mail::send() and the
 * notifications whose view is an e-mail of Letterpress built by it.
 */
final class LetterpressServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/letterpress.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'letterpress');
        $this->app->singleton(EmailRenderer::class, static fn (Application $app): EmailRenderer => self::renderer($app));
        $this->app->singleton(BuiltEmails::class);
        $this->app->singleton(BladeTemplates::class, static fn (Application $app): BladeTemplates => new BladeTemplates(self::finder($app), trim((string) $app->make('config')->get('letterpress.component_directory'), '/')));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => $this->app->configPath('letterpress.php')], 'letterpress-config');
        }
        $this->app->make(Dispatcher::class)->listen(MessageSending::class, [BuiltEmails::class, 'handle']);
        // After the other packages gave their engine (Livewire)
        $this->app->booted(static function (Application $app): void {
            $views = $app->make('view');
            if (!$views instanceof Factory) {
                return;
            }
            $inner = $views->getEngineResolver()->resolve('blade');
            $engine = new MailViewEngine(
                $inner,
                static fn (): EmailRenderer => $app->make(EmailRenderer::class),
                static fn (): BladeTemplates => $app->make(BladeTemplates::class),
                $app->make(BuiltEmails::class),
            );
            $views->getEngineResolver()->register('blade', static fn (): MailViewEngine => $engine);
        });
    }

    private static function renderer(Application $app): EmailRenderer
    {
        /** @var array{theme: ?string, themes: array<string, string>, css: list<string>, defaults: array<string, array<string, mixed>>, variants: array<string, array<string, array<string, mixed>>>, component_directory: string, components: list<class-string>, tailwind: bool, minify: bool, utm: array{parameters: array<string, string>, domains: list<string>}, cache: bool} $config */
        $config = $app->make('config')->get('letterpress');
        $compiled = rtrim((string) $app->make('config')->get('view.compiled'), '/');

        $builder = EmailRendererBuilder::create()
            ->setViewFinder(self::finder($app))
            // With the views of the application: view:clear clears them too
            ->setCacheDirectory($compiled)
            ->setComponentFactory(new ContainerComponentFactory($app))
            ->setComponentDirectory($config['component_directory'])
            ->setMinify($config['minify'])
            ->setUtm($config['utm']['parameters'], $config['utm']['domains'])
            ->setLogger($app->make(LoggerInterface::class))
            ->share('app', $app);
        if ($app instanceof \Illuminate\Container\Container) {
            $builder->setContainer($app);
        }
        $builder->setTheme(null !== $config['theme']
            ? ThemeCss::theme($config['theme'], $config['defaults'], $config['variants'])
            : new Theme(components: $config['defaults'], variants: $config['variants']));
        foreach ($config['themes'] as $name => $file) {
            $builder->addTheme($name, ThemeCss::theme($file, $config['defaults'], $config['variants']));
        }
        foreach ($config['css'] as $file) {
            $builder->addCssFile($file);
        }
        foreach ($config['components'] as $class) {
            $builder->addComponent($class);
        }
        foreach ($app->make('blade.compiler')->getCustomDirectives() as $name => $handler) {
            $builder->addDirective($name, $handler);
        }
        if ($config['tailwind']) {
            $builder->enableTailwind(stateCacheFile: $compiled.'/letterpress-tailwind.php');
        }
        if ($config['cache']) {
            $builder->setCache($app->make('cache.psr6'));
        }

        return $builder->build();
    }

    /**
     * The finder of the views the application uses, with the directories and the namespaces its packages have added:
     * "view.finder" is a new one each time.
     */
    private static function finder(Application $app): FileViewFinder
    {
        $views = $app->make('view');
        $finder = $views instanceof Factory ? $views->getFinder() : null;

        return $finder instanceof FileViewFinder ? $finder : throw new \LogicException(\sprintf('Letterpress needs the views in files, the finder of the views is %s', get_debug_type($finder)));
    }
}

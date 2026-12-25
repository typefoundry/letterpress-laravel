# Letterpress for Laravel

HTML emails of components in Blade: the tags (`<Button>`, `<Section>`), their look in your CSS, the tables and inline
styles Outlook and Gmail need. For Laravel 11, 12 and 13, in production too.

**[What it does, with examples](https://typefoundry.github.io/letterpress-preview/laravel/)** ·
[Documentation](https://typefoundry.github.io/letterpress-blade-docs/)

[![The preview: an email beside its Blade code](https://typefoundry.github.io/letterpress-preview/screenshot-laravel.png)](https://typefoundry.github.io/letterpress-preview/laravel/)

> [!WARNING]
> **An independent open source package. Not affiliated with or endorsed by Laravel.**

```bash
composer require typefoundry/letterpress-laravel
composer require --dev typefoundry/letterpress-laravel-dev    # the preview, /_email
```

```blade
{{-- resources/views/emails/welcome.blade.php --}}
<Html>
    <Body>
        <Container class="sheet">
            <Heading>Welcome, {{ $name }}!</Heading>
            <Button :href="$url">Get started</Button>
        </Container>
    </Body>
</Html>
```

```php
return new Content(view: 'emails.welcome', with: ['name' => 'Ann', 'url' => $url]);
```

That is all: a view that starts with `<Html>`, or with your component that does, is built by Letterpress when it is
mailed, and gets a text version. The other mails are left as they are.

The documentation: [letterpress-blade-docs](https://typefoundry.github.io/letterpress-blade-docs/). [Changelog](CHANGELOG.md).

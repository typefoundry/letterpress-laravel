<?php

return [
    // The look of all the emails, a CSS file: resource_path('css/email.css')
    'theme' => null,

    // More themes, for <Html theme="promo">: ['promo' => resource_path('css/email-promo.css')]. A theme starts from
    // another one with @import "email.css"
    'themes' => [],

    // More CSS of all the emails: files or directories
    'css' => [],

    // Props every tag of a component has: ['Button' => ['bulletproof' => true]]
    'defaults' => [],

    // Sets of props by a name: ['Button' => ['wide' => ['width' => 'full']]] is <Button wide>
    'variants' => [],

    // Your components without a class, among the views: <Card> is emails/components/card.blade.php
    'component_directory' => 'emails/components',

    // Your components with a class, #[AsEmailComponent]: [App\Mail\Components\Price::class]
    'components' => [],

    // Tailwind classes: composer require tailwindphp/tailwindphp
    'tailwind' => false,

    // The HTML without its whitespace: Gmail clips an email over 102 KB
    'minify' => true,

    // Added to the links: ['utm_source' => 'email', 'utm_campaign' => '{email}']; domains: the links tagged, empty is all
    'utm' => ['parameters' => [], 'domains' => []],

    // Keep the built emails with substitutions and the CSS of Tailwind in the cache: composer require symfony/cache
    'cache' => false,
];

<?php

use Symfony\Component\Finder\Finder;

/** What ties this module to one system belongs in an integrator module of that system. */
it('knows nothing of the systems that use it', function () {
    $folders = array_filter(array_map(fn (string $folder): string => __DIR__.'/../'.$folder, ['src', 'config', 'routes', 'database']), is_dir(...));
    $found = [];
    foreach ((new Finder)->files()->name('*.php')->in($folders) as $file) {
        if (preg_match('/(?<![\w\\\\])\\\\?App\\\\+\w/', $file->getContents())) {
            $found[] = $file->getRelativePathname();
        }
    }

    expect($found)->toBe([]);
});

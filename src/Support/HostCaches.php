<?php

namespace InEngine\Modulus\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;

/**
 * A host with cached configuration and routes does not see a module that was just turned on. Build again
 * what was cached, and nothing else, and have the queue workers start over.
 */
class HostCaches
{
    public function __construct(private Application $app, private Kernel $artisan) {}

    /**
     * To build the caches, Laravel starts a second application in this process and puts it in place of the
     * first. The rest of the page would then come from the wrong one, so this waits until it was sent.
     */
    public function refreshAfterResponse(): void
    {
        $this->app->terminating($this->refresh(...));
    }

    public function refresh(): void
    {
        $files = [];
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            $this->artisan->call('config:cache');
            $files[] = $this->app->getCachedConfigPath();
        }
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            $this->artisan->call('route:cache');
            $files[] = $this->app->getCachedRoutesPath();
        }
        $files[] = $this->app->bootstrapPath('cache/packages.php');
        $files[] = $this->app->bootstrapPath('cache/services.php');
        foreach ($files as $file) {
            if (function_exists('opcache_invalidate') && is_file($file)) {
                @opcache_invalidate($file, true); // Servers often never look at the file again.
            }
        }
        $this->artisan->call('queue:restart');
    }
}

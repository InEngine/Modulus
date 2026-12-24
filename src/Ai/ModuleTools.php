<?php

namespace InEngine\Modulus\Ai;

use InEngine\Modulus\ModuleServiceProvider;

/**
 * MCP tools of the enabled modules, for two kinds of assistants:
 *
 * - development tools go to Laravel Boost, for a developer's assistant on their own machine
 * - app tools are read-only looks at the running site, offered through `inengine/ai-connector`
 *
 * Only class names are kept, so a module works the same on a host without `laravel/mcp`.
 * Modules add theirs in {@see ModuleServiceProvider::modulusBoostTools()} and
 * {@see ModuleServiceProvider::modulusAppTools()}.
 */
final class ModuleTools
{
    /** @var list<class-string> */
    private array $development = [];

    /** @var array<string, array{class: class-string, about: string, package: string}> */
    private array $app = [];

    /**
     * @param  list<class-string>  $tools
     */
    public function addDevelopment(array $tools): void
    {
        $this->development = array_values(array_unique([...$this->development, ...$tools]));
    }

    /**
     * @param  array<string, array{class-string, string}>  $tools  Name of the tool => its class, and words for the person who allows it
     */
    public function addApp(string $package, array $tools): void
    {
        foreach ($tools as $name => [$class, $about]) {
            $this->app[$name] = ['class' => $class, 'about' => $about, 'package' => $package];
        }
    }

    /**
     * @return list<class-string>
     */
    public function development(): array
    {
        return $this->development;
    }

    /**
     * @return array<string, array{class: class-string, about: string, package: string}>
     */
    public function app(): array
    {
        return $this->app;
    }
}

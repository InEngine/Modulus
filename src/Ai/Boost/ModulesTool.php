<?php

namespace InEngine\Modulus\Ai\Boost;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use InEngine\Modulus\Ai\ModuleGuide;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Laravel Boost loads this when it is installed. Nothing else in Modulus needs `laravel/mcp`.
 */
#[IsReadOnly]
class ModulesTool extends Tool
{
    protected string $name = 'inengine-modules';

    protected string $description = 'InEngine modules of this application. Without "package": all modules, whether they are enabled, and what they are for. With "package" (such as "inengine/user"): what it provides and needs, its path, and its guideline and skills. Read those before you change code that uses the module.';

    /** Boost calls handle() with the request only, so what a tool needs comes in here. */
    public function __construct(private readonly ModuleGuide $guide) {}

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['package' => $schema->string()->description('Composer name of one module')];
    }

    public function handle(Request $request): Response
    {
        $package = $request->get('package');
        if (! is_string($package) || $package === '') {
            return Response::json($this->guide->all());
        }
        $module = $this->guide->of($package);

        return $module === null ? Response::error("There is no module \"$package\" here. Call this without a package to see all.") : Response::json($module);
    }
}

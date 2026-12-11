<?php

namespace SquidWeb\CentralAi\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \SquidWeb\CentralAi\Job text(string|array $input, array $options = [])
 * @method static \SquidWeb\CentralAi\Job task(string $useCase, array $input, array $options = [])
 * @method static \SquidWeb\CentralAi\Job image(string $prompt, array $options = [])
 * @method static \SquidWeb\CentralAi\Job tool(string $tool, array $input, array $options = [])
 * @method static \SquidWeb\CentralAi\Job job(string $id)
 * @method static \SquidWeb\CentralAi\Job wait(\SquidWeb\CentralAi\Job|string $job, int $timeout = 120, float $interval = 2.0)
 * @method static array batch(array $items, array $options = [])
 * @method static array batchStatus(string $id)
 * @method static array batchItems(string $id, int $page = 1, int $perPage = 100, ?string $status = null)
 * @method static array upload(string $path, ?string $filename = null)
 * @method static array usage(array $query = [])
 * @method static array models()
 * @method static array tasks()
 * @method static array tools()
 *
 * @see \SquidWeb\CentralAi\CentralAi
 */
class CentralAi extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \SquidWeb\CentralAi\CentralAi::class;
    }
}

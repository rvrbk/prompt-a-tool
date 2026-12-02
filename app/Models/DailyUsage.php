<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * How many AI calls were made per day, by kind and by where they came from. Only counts, never ideas or users.
 */
class DailyUsage extends Model
{
    protected $table = 'daily_usage';

    public $timestamps = false;

    protected $fillable = ['day', 'kind', 'source', 'count'];

    public const KIND_PROMPTS = 'prompts';

    public const KIND_QUESTIONS = 'questions';

    public const KIND_ROAST = 'roast';

    public const KIND_SURPRISE = 'surprise';

    public const SOURCE_WEB = 'web';

    public const SOURCE_MCP = 'mcp';

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    /**
     * Count one successful AI call. Never throws, so a counting problem cannot break a generation.
     */
    public static function record(string $kind, string $source): void
    {
        try {
            $key = ['day' => today()->toDateString(), 'kind' => $kind, 'source' => $source];

            if (static::where($key)->increment('count') > 0) {
                return;
            }

            try {
                static::create($key + ['count' => 1]);
            } catch (UniqueConstraintViolationException) {
                static::where($key)->increment('count');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

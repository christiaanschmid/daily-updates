<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An idea, problem or comment someone sent from the app's feedback form. It is
 * always kept on the hosted app: the Mac app sends its feedback there.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $kind One of the KINDS keys.
 * @property string $message
 * @property string $source "web" or "desktop".
 * @property string|null $reply_to An email address to answer, when one was given.
 * @property string|null $page The page it was sent from.
 * @property string|null $app_version
 * @property-read User|null $user The account it came from; none when it was deleted, or the Mac doesn't sync.
 */
class Feedback extends Model
{
    /**
     * What the feedback is about, with the label the form shows.
     */
    public const KINDS = [
        'idea' => 'Idea',
        'problem' => 'Problem',
        'other' => 'Something else',
    ];

    public const MAX_MESSAGE_LENGTH = 5000;

    protected $table = 'feedback';

    protected $fillable = ['user_id', 'kind', 'message', 'source', 'reply_to', 'page', 'app_version'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Validation rules for the fields someone fills in.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'kind' => ['required', 'in:'.implode(',', array_keys(self::KINDS))],
            'message' => ['required', 'string', 'min:3', 'max:'.self::MAX_MESSAGE_LENGTH],
            'reply_to' => ['nullable', 'email', 'max:255'],
        ];
    }
}

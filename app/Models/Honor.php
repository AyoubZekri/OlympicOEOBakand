<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the loyalty and encouragement register (سجلّ الوفاء والتحفيز) */
class Honor extends Model
{
    public const KINDS = ['loyalty', 'motivation'];

    protected $fillable = ['kind', 'is_member', 'individual_id', 'name', 'contribution', 'appreciation', 'honored_on', 'meeting_id', 'created_by'];

    protected $casts = ['is_member' => 'boolean'];

    /** The member honoured (null: from outside the club, or deleted since) */
    public function individual()
    {
        return $this->belongsTo(Individual::class);
    }

    /** The meeting they were honoured in */
    public function meeting()
    {
        return $this->belongsTo(Meeting::class);
    }
}

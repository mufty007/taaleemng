<?php

namespace App\Models;

use App\Enums\RideDirection;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A student on a bus route for a session, at a stop.
 *
 * @property RideDirection $direction
 * @property Carbon $started_on
 * @property Carbon|null $ended_on
 */
#[Fillable(['transport_route_id', 'student_id', 'academic_session_id', 'stop', 'direction', 'started_on', 'ended_on'])]
class TransportRider extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['direction' => RideDirection::class, 'started_on' => 'date', 'ended_on' => 'date'];
    }

    /**
     * @return BelongsTo<TransportRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'transport_route_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

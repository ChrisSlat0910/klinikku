<?php

namespace App\Services;

use App\Models\Clinic;
use Carbon\CarbonImmutable;
use DateTimeZone;

class ClinicCalendar
{
    public function timezone(int $clinicId): DateTimeZone
    {
        $name = Clinic::find($clinicId, ['timezone'])?->timezone;
        if (! is_string($name) || ! in_array($name, DateTimeZone::listIdentifiers(), true)) {
            $name = 'Asia/Jakarta';
        }

        return new DateTimeZone($name);
    }

    public function today(int $clinicId): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone($clinicId))->startOfDay();
    }
}

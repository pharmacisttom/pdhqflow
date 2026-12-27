<?php

namespace App\Services;

/**
 * One entry point for the patient master (HIMPRO 251 pt.pt / pt.ptclass).
 * Automated tests and the isolated local lab receive synthetic records only;
 * every other environment reads the read-only HIMPRO replica.
 */
class PatientDirectory
{
    public function synthetic(): bool
    {
        return app()->environment('testing') || (bool) config('flow.lab');
    }

    public function source(): string
    {
        return $this->synthetic() ? 'mock' : 'himpro_251';
    }

    /** Demographics + eligibility rows without the national ID card number. */
    public function find(string $hn): ?array
    {
        return $this->synthetic() ? SyntheticPatients::find($hn) : Hospital::patientByHn($hn);
    }

    /** Same record including cardid, only for building the opd.opd row. */
    public function forWrite(string $hn): ?array
    {
        return $this->synthetic() ? SyntheticPatients::findForWrite($hn) : Hospital::patientForWrite($hn);
    }
}

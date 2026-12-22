<?php

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\StaffGuidance;
use App\Services\RecurringIssues\Rumah123UploadGuidance;

final class OperationalStaffGuidance implements StaffGuidance
{
    public function rumah123Upload(): string
    {
        return Rumah123UploadGuidance::SHORT;
    }
}

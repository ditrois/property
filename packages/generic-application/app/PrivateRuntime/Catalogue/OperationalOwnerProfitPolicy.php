<?php

namespace App\PrivateRuntime\Catalogue;

use App\Contracts\OwnerProfitPolicy;
final class OperationalOwnerProfitPolicy implements OwnerProfitPolicy
{
    public function shares(float $netIncome): array
    {
        return [['label' => \App\Support\RuntimePolicy::text('extension.texts.T_b38fb1d79a69f36fafb86995'), 'amount' => $netIncome / 3, 'basis' => '1/3'], ['label' => 'Devi', 'amount' => $netIncome / 3, 'basis' => '1/3']];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Finance;

use App\Http\Requests\StrictJsonRequest;

final class VoidInvoiceRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['reason' => ['bail', 'required', 'string', 'min:3', 'max:500']];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
    }
}

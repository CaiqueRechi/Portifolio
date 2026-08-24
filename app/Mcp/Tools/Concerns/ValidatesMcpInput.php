<?php

namespace App\Mcp\Tools\Concerns;

use Illuminate\Support\Facades\Validator;

trait ValidatesMcpInput
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateInput(array $input, array $rules): array
    {
        return Validator::make($input, $rules)->validate();
    }
}

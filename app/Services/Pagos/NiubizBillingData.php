<?php

namespace App\Services\Pagos;

final class NiubizBillingData
{
    /**
     * @return array<string, array<int, string|\Closure>>
     */
    public static function validationRules(): array
    {
        return [
            'email' => ['required', 'email', 'max:254'],
            'phone' => [
                'required',
                'string',
                'regex:/^\+?[0-9\s().-]{9,20}$/',
                'max:20',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
                    if (strlen($digits) < 9 || strlen($digits) > 15) {
                        $fail('El celular debe contener entre 9 y 15 dígitos.');
                    }
                },
            ],
            'address' => ['required', 'string', 'min:4', 'max:200'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'digits:5'],
        ];
    }

    public static function sessionKey(int $attemptId): string
    {
        return 'niubiz.billing.'.$attemptId;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{email: string, phone: string, address: string, city: string, state: string, postal_code: string}
     */
    public static function normalize(array $data): array
    {
        return [
            'email' => mb_strtolower(trim((string) $data['email'])),
            'phone' => preg_replace('/[\s().-]+/', '', trim((string) $data['phone'])) ?? '',
            'address' => trim((string) $data['address']),
            'city' => trim((string) $data['city']),
            'state' => trim((string) $data['state']),
            'postal_code' => trim((string) $data['postal_code']),
        ];
    }

    /**
     * @param  array{email: string, phone: string, address: string, city: string, state: string, postal_code: string}  $data
     * @return array<string, string>
     */
    public static function dataMap(array $data): array
    {
        return [
            'cardholderCity' => $data['city'],
            'cardholderCountry' => 'PE',
            'cardholderAddress' => $data['address'],
            'cardholderPostalCode' => $data['postal_code'],
            'cardholderState' => $data['state'],
            'cardholderPhoneNumber' => $data['phone'],
        ];
    }
}

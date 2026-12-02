<?php

namespace App\Actions\Hr;

use App\Enums\PayMethod;
use App\Enums\PermissionKey;
use App\Enums\StaffKind;
use App\Models\Staff;
use App\Models\User;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The staff file (Sprint 14, step 1): employment details, private details and how the person
 * is paid. Only staff who manage HR change it (Obed's choice A). Private details are encrypted
 * by the model; changes to them are logged by field name only, never their values.
 */
class SaveStaffFile
{
    public const SECTIONS = ['employment', 'personal', 'pay'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $by, Staff $staff, string $section, array $data): Staff
    {
        self::authorize($by);

        $fields = match ($section) {
            'employment' => $this->employment($data),
            'personal' => $this->personal($data),
            'pay' => $this->pay($data),
            default => throw ValidationException::withMessages(['section' => 'Unknown part of the staff file.']),
        };

        $changedPrivate = array_values(array_filter(Staff::PRIVATE, fn (string $f) => array_key_exists($f, $fields) && $staff->getAttribute($f) !== $fields[$f]));
        $staff->forceFill($fields)->save(); // plain fields are logged by the model's activity log
        if ($changedPrivate !== []) {
            activity('staff')->performedOn($staff)->causedBy($by)->event('private_details_changed')
                ->withProperties(['fields' => $changedPrivate])->log('private details changed');
        }

        return $staff;
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::HrManage->value)) {
            throw new AuthorizationException('Only staff who manage HR can change staff files.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function employment(array $data): array
    {
        $kind = StaffKind::tryFrom((string) ($data['kind'] ?? '')) ?? throw ValidationException::withMessages(['kind' => 'Choose the kind of engagement.']);
        $employed = $this->date($data, 'employed_on');
        $probation = $this->date($data, 'probation_ends_on');
        $contract = $this->date($data, 'contract_ends_on');
        if ($employed !== null && $probation !== null && $probation->lte($employed)) {
            throw ValidationException::withMessages(['probation_ends_on' => 'Probation must end after they started.']);
        }
        if ($employed !== null && $contract !== null && $contract->lte($employed)) {
            throw ValidationException::withMessages(['contract_ends_on' => 'The contract must end after they started.']);
        }
        if ($kind === StaffKind::Contract && $contract === null) {
            throw ValidationException::withMessages(['contract_ends_on' => 'Give the date the contract ends.']);
        }

        $qualifications = [];
        foreach ((array) ($data['qualifications'] ?? []) as $q) {
            $name = trim((string) ($q['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $year = trim((string) ($q['year'] ?? ''));
            if ($year !== '' && preg_match('/^(19|20)\d{2}$/', $year) !== 1) {
                throw ValidationException::withMessages(['qualifications' => "Give the year of \"{$name}\" as four digits, or leave it empty."]);
            }
            $qualifications[] = ['name' => mb_substr($name, 0, 100), 'institution' => mb_substr(trim((string) ($q['institution'] ?? '')), 0, 100), 'year' => $year];
        }

        return [
            'kind' => $kind,
            'job_title' => $this->text($data, 'job_title', 80),
            'department' => $this->text($data, 'department', 60),
            'grade' => $this->text($data, 'grade', 40),
            'employed_on' => $employed,
            'probation_ends_on' => $probation,
            'contract_ends_on' => $contract,
            'qualifications' => $qualifications === [] ? null : array_slice($qualifications, 0, 10),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function personal(array $data): array
    {
        $born = $this->date($data, 'date_of_birth');
        if ($born !== null && ($born->gt(CarbonImmutable::today()->subYears(15)) || $born->lt(CarbonImmutable::today()->subYears(90)))) {
            throw ValidationException::withMessages(['date_of_birth' => 'Check the date of birth.']);
        }
        $card = strtoupper(str_replace(' ', '', (string) ($data['ghana_card'] ?? '')));
        if ($card !== '' && preg_match('/^GHA-\d{9}-\d$/', $card) !== 1) {
            throw ValidationException::withMessages(['ghana_card' => 'Enter the Ghana Card number as on the card, like GHA-123456789-0.']);
        }
        $ssnit = strtoupper(str_replace(' ', '', (string) ($data['ssnit_number'] ?? '')));
        if ($ssnit !== '' && preg_match('/^[A-Z]\d{12}$/', $ssnit) !== 1) {
            throw ValidationException::withMessages(['ssnit_number' => 'Enter the SSNIT number: a letter and 12 digits, like C123456789012.']);
        }
        $kinPhone = trim((string) ($data['next_of_kin_phone'] ?? ''));

        return [
            'date_of_birth' => $born?->toDateString(),
            'ghana_card' => $card === '' ? null : $card,
            'ssnit_number' => $ssnit === '' ? null : $ssnit,
            'address' => $this->text($data, 'address', 200),
            'next_of_kin_name' => $this->text($data, 'next_of_kin_name', 100),
            'next_of_kin_relationship' => $this->text($data, 'next_of_kin_relationship', 40),
            'next_of_kin_phone' => $kinPhone === '' ? null : (Phone::normalise($kinPhone) ?? throw ValidationException::withMessages(['next_of_kin_phone' => 'Enter a Ghana phone number.'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pay(array $data): array
    {
        $method = ($data['pay_method'] ?? '') === '' ? null
            : (PayMethod::tryFrom((string) $data['pay_method']) ?? throw ValidationException::withMessages(['pay_method' => 'Choose how they are paid.']));
        $account = preg_replace('/\s+/', '', (string) ($data['bank_account'] ?? '')) ?? '';
        $momo = trim((string) ($data['momo_number'] ?? ''));
        $bank = $this->text($data, 'bank_name', 80);

        if ($account !== '' && preg_match('/^\d{8,20}$/', $account) !== 1) {
            throw ValidationException::withMessages(['bank_account' => 'Enter the account number: 8 to 20 digits.']);
        }
        if ($method === PayMethod::Bank && ($account === '' || $bank === null)) {
            throw ValidationException::withMessages(['bank_account' => 'Give the bank and account number, or choose another way to pay.']);
        }
        $momo = $momo === '' ? null : (Phone::normalise($momo) ?? throw ValidationException::withMessages(['momo_number' => 'Enter a Ghana mobile money number.']));
        if ($method === PayMethod::MobileMoney && $momo === null) {
            throw ValidationException::withMessages(['momo_number' => 'Give the mobile money number, or choose another way to pay.']);
        }

        return [
            'pay_method' => $method,
            'bank_name' => $bank,
            'bank_branch' => $this->text($data, 'bank_branch', 80),
            'bank_account' => $account === '' ? null : $account,
            'momo_number' => $momo,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function text(array $data, string $field, int $max): ?string
    {
        $value = trim((string) ($data[$field] ?? ''));
        if (mb_strlen($value) > $max) {
            throw ValidationException::withMessages([$field => "Keep it under {$max} characters."]);
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function date(array $data, string $field): ?CarbonImmutable
    {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw ValidationException::withMessages([$field => 'Enter a date.']);
        }

        return CarbonImmutable::parse($value);
    }
}

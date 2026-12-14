<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @return array<string, string> errors keyed by field
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $ruleList = array_filter(explode('|', $ruleString));

            foreach ($ruleList as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                if ($name === 'required') {
                    if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && empty($value))) {
                        $errors[$field] = 'Bu alan zorunludur.';
                        break;
                    }
                    continue;
                }

                if ($value === null || $value === '') {
                    continue;
                }

                if ($name === 'email' && !filter_var((string) $value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = 'Gecerli bir e-posta adresi giriniz.';
                    break;
                }

                if ($name === 'min' && is_string($value) && mb_strlen($value) < (int) $param) {
                    $errors[$field] = "En az {$param} karakter olmalidir.";
                    break;
                }

                if ($name === 'max' && is_string($value) && mb_strlen($value) > (int) $param) {
                    $errors[$field] = "En fazla {$param} karakter olmalidir.";
                    break;
                }

                if ($name === 'integer' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $errors[$field] = 'Tam sayi olmalidir.';
                    break;
                }

                if ($name === 'numeric' && !is_numeric($value)) {
                    $errors[$field] = 'Sayisal bir deger olmalidir.';
                    break;
                }

                if ($name === 'in') {
                    $allowed = explode(',', (string) $param);
                    if (!in_array((string) $value, $allowed, true)) {
                        $errors[$field] = 'Gecersiz secenek.';
                        break;
                    }
                }

                if ($name === 'date' && strtotime((string) $value) === false) {
                    $errors[$field] = 'Gecerli bir tarih giriniz.';
                    break;
                }
            }
        }

        return $errors;
    }
}

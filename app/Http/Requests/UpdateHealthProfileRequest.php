<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateHealthProfileRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'leaderboard_alias' => ['required', 'string', 'max:40', 'regex:/[\p{L}\p{N}]/u'],
            'weight_kg' => ['required', 'numeric', 'decimal:0,2', 'between:1,1000'],
            'height_cm' => ['required', 'numeric', 'decimal:0,2', 'between:1,300'],
            'age' => ['required', 'integer', 'between:1,120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'leaderboard_alias.required' => 'กรุณากรอกนามแฝง',
            'leaderboard_alias.string' => 'กรุณากรอกนามแฝงเป็นข้อความ',
            'leaderboard_alias.max' => 'นามแฝงต้องไม่เกิน 40 ตัวอักษร',
            'leaderboard_alias.regex' => 'นามแฝงต้องมีตัวอักษรหรือตัวเลขอย่างน้อย 1 ตัว',
            'weight_kg.required' => 'กรุณากรอกน้ำหนัก',
            'weight_kg.between' => 'กรุณากรอกน้ำหนัก 1–1,000 กิโลกรัม',
            'height_cm.required' => 'กรุณากรอกส่วนสูง',
            'height_cm.between' => 'กรุณากรอกส่วนสูง 1–300 เซนติเมตร',
            'numeric' => 'กรุณากรอกตัวเลข',
            'decimal' => 'กรุณากรอกทศนิยมไม่เกิน 2 ตำแหน่ง',
            'age.required' => 'กรุณากรอกอายุ',
            'age.integer' => 'กรุณากรอกอายุเป็นจำนวนเต็ม',
            'age.between' => 'กรุณากรอกอายุ 1–120 ปี',
        ];
    }
}

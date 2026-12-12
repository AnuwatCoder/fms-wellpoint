<?php

namespace App\Services\Ai;

final readonly class AiResult
{
    public function __construct(
        public string $status,
        public ?string $text = null,
        public ?int $httpStatus = null,
        public ?int $tokens = null,
    ) {}

    public function successful(): bool
    {
        return in_array($this->status, ['success', 'cached'], true);
    }

    public function message(): string
    {
        return match ($this->status) {
            'success' => 'เชื่อมต่อสำเร็จและได้รับข้อความตอบกลับ',
            'cached' => 'ใช้ผลจากแคช',
            'pending' => 'รอผลการเชื่อมต่อ',
            'disabled' => 'ปิดใช้งาน AI อยู่',
            'unconfigured' => 'ตรวจสอบการตั้งค่า AI บนเซิร์ฟเวอร์',
            'invalid_input' => 'ข้อมูลไม่ถูกต้องหรือยาวเกินกำหนด',
            'limit_reached' => 'โควตาวันนี้ไม่พอสำหรับคำขอนี้',
            'connection_error' => 'เชื่อมต่อไม่ได้หรือเกินเวลาที่กำหนด',
            'invalid_response' => 'ไม่ได้รับข้อความตามรูปแบบที่รองรับ',
            'http_error' => match ($this->httpStatus) {
                401, 403 => 'ผู้ให้บริการปฏิเสธสิทธิ์ โปรดตรวจสอบ API Key และสิทธิ์ของโมเดล',
                429 => 'ผู้ให้บริการจำกัดจำนวนคำขอหรือโควตา',
                default => 'ผู้ให้บริการตอบกลับด้วยข้อผิดพลาด',
            },
            default => 'บริการ AI ยังไม่พร้อมใช้งาน',
        };
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class PrivacyNoticeTest extends TestCase
{
    public function test_public_can_read_the_short_notice_with_project_duration_retention(): void
    {
        $response = $this->get(route('privacy.notice'));

        $response
            ->assertOk()
            ->assertViewIs('privacy-notice')
            ->assertSee('ประกาศความเป็นส่วนตัว (ฉบับย่อ)')
            ->assertSee('มหาวิทยาลัยสงขลานครินทร์ โดยคณะวิทยาการจัดการ')
            ->assertSee('dpo@psu.ac.th')
            ->assertSee('ระบบจัดเก็บข้อมูลส่วนบุคคลเฉพาะตลอดระยะเวลาที่โครงการดำเนินอยู่เท่านั้น')
            ->assertSee('เมื่อสิ้นสุดโครงการ ระบบจะลบ ทำลาย หรือทำให้ข้อมูลไม่สามารถระบุตัวบุคคลได้')
            ->assertSee('ข้อมูลที่เก็บและนำไปใช้อย่างไร')
            ->assertDontSee('วัตถุประสงค์และฐานการประมวลผล')
            ->assertSee('สิทธิของเจ้าของข้อมูล')
            ->assertSee(route('login'), false);
    }

    public function test_welcome_page_summarizes_privacy_controls_and_links_to_the_full_notice(): void
    {
        $response = $this->get(route('home'));

        $response
            ->assertOk()
            ->assertSee('คุณควบคุมข้อมูลได้')
            ->assertSee('อ่านประกาศฉบับเต็ม')
            ->assertSee(route('privacy.notice'), false);
    }
}

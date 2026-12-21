<?php

namespace Tests\Feature;

use Tests\TestCase;

class PrivacyNoticeTest extends TestCase
{
    public function test_public_can_read_the_notice_with_controller_contact_rights_and_configured_retention(): void
    {
        config()->set('wellpoint.evidence.retention_days', 90);

        $response = $this->get(route('privacy.notice'));

        $response
            ->assertOk()
            ->assertViewIs('privacy-notice')
            ->assertSee('มหาวิทยาลัยสงขลานครินทร์ โดยคณะวิทยาการจัดการ')
            ->assertSee('dpo@psu.ac.th')
            ->assertSee('หลังพ้น 90 วัน')
            ->assertSee('สิทธิของเจ้าของข้อมูล')
            ->assertSee(route('login'), false);
    }

    public function test_notice_discloses_when_evidence_retention_has_not_been_approved(): void
    {
        config()->set('wellpoint.evidence.retention_days');

        $response = $this->get(route('privacy.notice'));

        $response
            ->assertOk()
            ->assertSee('โครงการยังไม่ได้ประกาศจำนวนวันเก็บภาพหลักฐาน')
            ->assertSee('ต้องอนุมัติระยะเวลาก่อนเปิดใช้งานจริง');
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

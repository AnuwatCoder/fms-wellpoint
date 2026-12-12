<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Models\User;
use App\Services\EvidenceLifecycle;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout, EvidenceLifecycle $lifecycle): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $this->reset('password');
        $requestId = $lifecycle->deleteOrRequestReview($user);
        if ($requestId !== null) {
            $this->addError('password', "บันทึกคำขอลบบัญชีเลขที่ {$requestId} แล้ว มีประวัติคะแนนหรือการแลกรางวัลที่ต้องตรวจสอบก่อน บัญชียังใช้งานได้");
            return;
        }

        $user->setRememberToken(null);
        $logout();
        $this->dispatch('account-deleted');

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                ยืนยันรหัสผ่านเพื่อลบบัญชีและส่งภาพหลักฐานเข้าคิวลบ หากมีประวัติคะแนนหรือแลกรางวัล ระบบจะส่งคำขอให้ผู้ดูแลตรวจสอบก่อนและแจ้งเลขคำขอ
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>

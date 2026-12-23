<?php

namespace App\Livewire\Profile;

use App\Http\Requests\Dashboard\Profile\UpdateProfileRequest;
use App\Models\User;
use App\Services\Dashboard\Profile\UpdateProfileService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

class UpdateProfile extends Component
{
    public string $name = '';

    public string $email = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->authorizeForUser($user, 'updateProfile', $user);

        $this->name = $user->name;
        $this->email = $user->email;
    }

    public function save(UpdateProfileService $service): void
    {
        $user = $this->user();

        $this->authorizeForUser($user, 'updateProfile', $user);

        $this->email = Str::lower(trim($this->email));

        $request = UpdateProfileRequest::createFrom(request());
        $request->setUserResolver(fn () => $user);

        $validated = $this->validate($request->rulesForGuard('web'));

        $service->handle(
            user: $user,
            name: $validated['name'],
            email: $validated['email'],
        );

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الحفظ',
            'message' => 'تم تحديث بيانات الملف الشخصي.',
        ]);

        $this->redirect(route('profile.show'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.profile.update-profile');
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}

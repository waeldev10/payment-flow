<?php

namespace App\Livewire\Dashboard\Profile;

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
        $user = $this->admin();

        $this->authorizeForUser($user, 'update', $user);

        $this->name = $user->name;
        $this->email = $user->email;
    }

    public function save(UpdateProfileService $service): void
    {
        $user = $this->admin();

        $this->authorizeForUser($user, 'update', $user);

        $this->email = Str::lower(trim($this->email));

        $request = UpdateProfileRequest::createFrom(request());
        $request->setUserResolver(fn () => $user);

        $validated = $this->validate($request->rulesForGuard('admin'));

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

        $this->redirect(route('dashboard.profile.show'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.dashboard.profile.update-profile');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}

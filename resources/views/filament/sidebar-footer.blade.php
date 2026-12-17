{{-- Who is signed in and where they work, plus the two places admins jump to most. --}}
@php
    $user = auth()->user();
    $scope = $user?->isSuperAdmin() ? 'Toàn hệ thống' : ($user?->primaryBranch()?->name ?? 'Chưa gán chi nhánh');
@endphp
@if ($user)
    <div class="campe-sidebar-card">
        <div>
            <small>{{ $user->role->getLabel() }}</small>
            <strong>{{ $scope }}</strong>
        </div>
        <nav aria-label="Lối tắt">
            <a href="{{ route('home') }}" target="_blank" rel="noopener">
                <x-filament::icon icon="heroicon-m-globe-asia-australia" />Website
            </a>
            @if ($user->canAccessStaffPortal())
                <a href="{{ route('staff.home') }}">
                    <x-filament::icon icon="heroicon-m-device-tablet" />Cổng nhân viên
                </a>
            @endif
        </nav>
    </div>
@endif

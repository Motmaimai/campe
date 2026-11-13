<x-layouts.app :title="__('Thực đơn').' · '.$branch->name" :description="__('Cà phê, trà và đồ ăn nhẹ bên lửa trại tại :name. Gọi món trước trên điện thoại.', ['name' => $branch->name])" header-variant="forest">
    <x-checkout.header :title="__('Thực đơn :name', ['name' => $branch->name])"
                       :crumbs="[$branch->name => route('branches.show', $branch)]"
                       :steps="[__('Chọn món'), __('Thông tin & thanh toán'), __('Theo dõi đơn')]" :current="1" />
    <section class="container-campe mt-4">
        <livewire:ordering.menu-board :branch="$branch" />
    </section>
</x-layouts.app>

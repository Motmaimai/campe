<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A sign-in through an external provider was refused; the message is shown to the visitor. */
final class SocialLoginRefused extends DomainException
{
    public static function emailNotVerified(): self
    {
        return new self('Google chưa xác minh địa chỉ email này, nên Campe không thể dùng nó để đăng nhập. Vui lòng xác minh email với Google hoặc đăng nhập bằng mật khẩu.');
    }

    public static function staffAccount(): self
    {
        return new self('Tài khoản nhân viên và quản trị không thể đăng nhập bằng Google. Vui lòng đăng nhập bằng email và mật khẩu.');
    }

    public static function inactive(): self
    {
        return new self('Tài khoản này đã bị khóa. Vui lòng liên hệ Campe để được hỗ trợ.');
    }

    public static function alreadyLinkedElsewhere(): self
    {
        return new self('Tài khoản Campe với email này đã được liên kết với một tài khoản Google khác.');
    }

    public function status(): int
    {
        return 403;
    }
}

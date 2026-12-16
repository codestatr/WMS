<?php

declare(strict_types=1);

return [
    'login.title'           => 'Sign In',
    'login.email_or_phone'  => 'Email or Phone',
    'login.password'        => 'Password',
    'login.remember_me'     => 'Remember me',
    'login.submit'          => 'Sign In',
    'login.forgot_password' => 'Forgot password?',
    'login.no_account'      => "Don't have an account?",
    'login.register'        => 'Register',
    'login.invalid'         => 'Invalid credentials.',
    'login.too_many'        => 'Too many login attempts. Please wait :seconds seconds.',
    'login.account_inactive' => 'Your account is not active. Please contact support.',

    'register.title'        => 'Create Account',
    'register.name'         => 'Full Name',
    'register.email'        => 'Email Address',
    'register.phone'        => 'Phone Number',
    'register.password'     => 'Password',
    'register.confirm_password' => 'Confirm Password',
    'register.submit'       => 'Create Account',
    'register.have_account' => 'Already have an account?',
    'register.success'      => 'Account created. Please verify your email.',

    'verify.title'          => 'Verify Your Account',
    'verify.sent'           => 'A verification code was sent to :destination.',
    'verify.code'           => 'Verification Code',
    'verify.submit'         => 'Verify',
    'verify.resend'         => 'Resend code',
    'verify.invalid'        => 'Invalid or expired code.',

    'reset.title'           => 'Reset Password',
    'reset.email'           => 'Email Address',
    'reset.submit'          => 'Send Reset Link',
    'reset.sent'            => 'If that email exists, a reset link has been sent.',
    'reset.new_password'    => 'New Password',
    'reset.confirm'         => 'Confirm New Password',
    'reset.expired'         => 'This reset link has expired.',
    'reset.success'         => 'Password reset successfully. Please sign in.',

    'password.weak'         => 'Password does not meet strength requirements.',
    'password.weak_detail'  => 'Password must include :requirements.',
    'password.requirements' => 'At least :min characters, including uppercase, lowercase, number, and special character.',

    'two_factor.title'      => 'Two-Factor Verification',
    'two_factor.prompt'     => 'Enter the code sent to :destination.',
    'two_factor.code'       => 'One-Time Code',
    'two_factor.submit'     => 'Verify',
    'two_factor.invalid'    => 'Invalid code. Please try again.',
    'verify.code_hint'      => 'Enter the 6-digit code',

    'session.expired'       => 'Your session has expired. Please sign in again.',
    'logout.success'        => 'You have been signed out.',

    'reauth.title'          => 'Confirm Your Identity',
    'reauth.prompt'         => 'Please re-enter your password to continue.',
    'reauth.submit'         => 'Confirm',
    'reauth.invalid'        => 'Incorrect password.',
];

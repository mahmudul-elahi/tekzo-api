<x-mail::message>
# Your account is ready

Hello {{ $customerName }},

Thank you for your order. We created an account for you so you can track this order and see all your future orders in one place.

<x-mail::panel>
**Email:** {{ $loginEmail }}<br>
**Password:** {{ $password }}
</x-mail::panel>

You can also log in with the mobile number you ordered with. For your security, please change this password after you log in.

<x-mail::button :url="$loginUrl">
Log in to your account
</x-mail::button>

If you did not place an order with us, please ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>

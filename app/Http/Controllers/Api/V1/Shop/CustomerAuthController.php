<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\CustomerToken;
use App\Models\ShopSetting;
use App\Models\User;
use App\Notifications\Shop\AdminCustomerRegisteredNotification;
use App\Notifications\Shop\CustomerPasswordResetNotification;
use App\Services\Shop\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'phone' => ['required', 'string', 'min:7', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $customer = User::query()->create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'password' => Hash::make($validated['password']),
            'is_admin' => false,
        ]);

        $this->cartService->mergeGuestCartIntoCustomer($customer, $this->guestCartToken($request));

        [$rawToken] = CustomerToken::issueFor(
            $customer,
            $request->header('X-Client-User-Agent') ?? $request->userAgent(),
            $request->header('X-Client-Ip'),
        );

        $recipients = ShopSetting::current()->notificationRecipients();
        if ($recipients !== []) {
            Notification::route('mail', $recipients)->notify(new AdminCustomerRegisteredNotification($customer));
        }

        return response()->json([
            'data' => [
                'token' => $rawToken,
                'user' => $this->formatUser($customer),
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($validated['login']);
        $user = User::query()
            ->where('email', strtolower($login))
            ->orWhere('phone', $login)
            ->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['The provided credentials are incorrect.'],
            ]);
        }

        $this->cartService->mergeGuestCartIntoCustomer($user, $this->guestCartToken($request));

        [$rawToken] = CustomerToken::issueFor(
            $user,
            $request->header('X-Client-User-Agent') ?? $request->userAgent(),
            $request->header('X-Client-Ip'),
        );

        return response()->json([
            'data' => [
                'token' => $rawToken,
                'user' => $this->formatUser($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var CustomerToken|null $token */
        $token = $request->attributes->get('customer_token');
        $token?->delete();

        return response()->json(['data' => ['logged_out' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $customer */
        $customer = $request->attributes->get('customer');

        return response()->json(['data' => $this->formatUser($customer)]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()->where('email', strtolower(trim($validated['email'])))->first();

        if ($user !== null) {
            $token = Password::broker()->createToken($user);
            $user->notify(new CustomerPasswordResetNotification($token, $user->email));
        }

        return response()->json([
            'data' => [
                'message' => 'If an account matches that email address, a password reset link has been sent.',
            ],
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker()->reset(
            [
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->customerTokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'data' => ['message' => 'Your password has been reset. You can now sign in.'],
        ]);
    }

    private function guestCartToken(Request $request): ?string
    {
        $token = $request->header('X-Cart-Token');

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'phone_verified_at' => $user->phone_verified_at?->toIso8601String(),
        ];
    }
}

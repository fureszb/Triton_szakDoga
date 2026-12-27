<?php

namespace App\Http\Controllers;

use App\Models\Szamla;
use App\Models\Ugyfel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    private const UZENETEK = [
        'nev.required' => 'A név megadása kötelező.',
        'email.required' => 'Az email megadása kötelező.',
        'email.unique' => 'Ezzel az email címmel már létezik felhasználó.',
        'role.required' => 'A szerepkör kiválasztása kötelező.',
        'ugyfel_id.exists' => 'A kiválasztott ügyfél nem létezik, vagy már másik felhasználóhoz tartozik.',
        'role.in' => 'A kiválasztott szerepkör nem létezik.',
        'password.required' => 'A jelszó megadása kötelező.',
        'password.min' => 'A jelszó legalább :min karakter legyen.',
    ];

    public function index()
    {
        $users = User::with('ugyfel')->get()->map(function ($user) {
            $user->ugyfelStatus = $user->ugyfel ? 'Van ügyfél' : 'Nincs ügyfél';

            return $user;
        });

        return view('users.index', compact('users'));
    }

    public function show($id)
    {
        $user = User::with('ugyfel')->findOrFail($id);

        return view('users.show', compact('user'));
    }

    public function create()
    {
        $ugyfelek = Ugyfel::whereNull('user_id')->get()->pluck('nev', 'id');

        return view('users.create', compact('ugyfelek'));
    }

    public function edit($id)
    {
        $user = User::with('ugyfel')->findOrFail($id);
        $ugyfelek = Ugyfel::whereNull('user_id')
            ->orWhere('id', optional($user->ugyfel)->id)
            ->get();

        return view('users.edit', compact('user', 'ugyfelek'));
    }

    public function store(Request $request)
    {
        // Hozzárendelt ügyfélnél a név és az email az ügyfél adataiból jön
        $ugyfel = $request->filled('ugyfel_id') ? Ugyfel::find($request->ugyfel_id) : null;
        if ($ugyfel) {
            $request->merge(['nev' => $ugyfel->nev, 'email' => $ugyfel->email]);
        }

        $adatok = $request->validate([
            'nev' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'role' => ['required', Rule::in(User::SZEREPKOROK)],
            'password' => ['required', Password::defaults()],
            'ugyfel_id' => ['nullable', Rule::exists('ugyfel', 'id')->whereNull('user_id')],
        ], self::UZENETEK);

        DB::transaction(function () use ($adatok, $ugyfel) {
            $user = User::create([
                'nev' => $adatok['nev'],
                'email' => $adatok['email'],
                'role' => $adatok['role'],
                'password' => Hash::make($adatok['password']),
            ]);

            $ugyfel?->update(['user_id' => $user->id]);
        });

        return redirect()->route('users.index')->with('success', 'Felhasználó sikeresen létrehozva.');
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validatedData = $request->validate([
            'nev' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in(User::SZEREPKOROK)],
            'ugyfel_id' => ['nullable', Rule::exists('ugyfel', 'id')
                ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id)))],
        ], self::UZENETEK);

        // Így mindig marad legalább egy admin
        if ($user->is($request->user()) && $validatedData['role'] !== $user->role) {
            return back()->withInput()->withErrors(['role' => 'A saját szerepkörödet nem módosíthatod.']);
        }

        DB::transaction(function () use ($user, $validatedData) {
            $user->update(Arr::only($validatedData, ['nev', 'email', 'role']));

            $ujUgyfelId = $validatedData['ugyfel_id'] ?? null;
            Ugyfel::where('user_id', $user->id)->whereKeyNot($ujUgyfelId ?? 0)->get()
                ->each->update(['user_id' => null]);

            if ($ujUgyfelId) {
                Ugyfel::findOrFail($ujUgyfelId)->update(['user_id' => $user->id]);
            }
        });

        return redirect()->route('users.index')->with('success', 'Felhasználó sikeresen frissítve.');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if ($user->is(auth()->user())) {
            return redirect()->route('users.index')->with('error', 'A saját fiókodat nem törölheted.');
        }

        if ($user->ugyfel && ($user->ugyfel->megrendelesek()->exists()
            || Szamla::withTrashed()->where('ugyfel_id', $user->ugyfel->id)->exists())) {
            return redirect()->route('users.index')
                ->with('error', 'A felhasználó nem törölhető, mert az ügyfeléhez megrendelés vagy számla tartozik.');
        }

        DB::transaction(function () use ($user) {
            Ugyfel::where('user_id', $user->id)->delete();
            $user->delete();
        });

        return redirect()->route('users.index')->with('success', 'Felhasználó és kapcsolódó ügyfelek sikeresen törölve.');
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Services\MemberAccount;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Individual;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class IndividualController extends Controller
{
    public function index()
    {
        // Load the relationship for addedBy and team if needed
        $individuals = Individual::with(['addedBy', 'team', 'documents'])->get();
        return response()->json($individuals);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|string',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'national_id' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'place_of_birth' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date',
            'Shirt_number' => 'nullable|integer',
            'email' => 'nullable|email|max:255',
            'position' => 'nullable|string|max:255',
            'preferred_foot' => 'nullable|string|in:يمين,يسار,كلتاهما',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:255',
            'national_id_document' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'medical_certificate' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'insurance_document' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'status' => 'nullable|string|in:active,inactive,suspended',
            'team_id' => 'nullable|exists:teams,id',
            'added_by' => 'nullable|exists:users,id',
            'photo' => 'nullable|file|mimes:jpeg,png,jpg,gif,svg,webp,heic,heif|max:5120',
            // Other documents: each a name and its file; and (editing) the ones taken off
            'extra_documents' => 'sometimes|array',
            'extra_documents.*.name' => 'required|string|max:255',
            'extra_documents.*.file' => 'required|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'remove_documents' => 'sometimes|array',
            'remove_documents.*' => 'integer',
            // The account's password, when it is chosen (from a role's window); else a random one
            'password' => 'nullable|string|min:6|max:50',
        ]);
        $password = $validated['password'] ?? null;
        unset($validated['extra_documents'], $validated['remove_documents'], $validated['password']);

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo')->store('photos', 'public');
        }

        if ($request->hasFile('national_id_document')) {
            $validated['national_id_document'] = $request->file('national_id_document')->store('documents', 'public');
        }

        if ($request->hasFile('medical_certificate')) {
            $validated['medical_certificate'] = $request->file('medical_certificate')->store('documents', 'public');
        }

        if ($request->hasFile('insurance_document')) {
            $validated['insurance_document'] = $request->file('insurance_document')->store('documents', 'public');
        }

        // Every member gets a user account; its email is the member's email, which must not be another account's login
        if (MemberAccount::emailTaken($validated['email'] ?? null)) {
            return response()->json(['message' => 'هذا البريد الإلكتروني مستعمل في حساب مستخدم آخر'], 422);
        }

        [$individual, $account] = DB::transaction(function () use ($validated, $request, $password) {
            $individual = Individual::create($validated);
            $this->saveDocuments($individual, $request);
            $account = MemberAccount::sync($individual);
            if ($password) {
                $account['user']->setPasswordWithCopy($password);
                $account['user']->save();
                $account['password'] = $password;
            }
            return [$individual->fresh(), $account];
        });

        return response()->json([
            'message' => 'Individual created successfully',
            'individual' => $individual,
            // Shown once: the account's login and its random password
            'account' => ['id' => $account['user']->id, 'email' => $account['user']->email, 'password' => $account['password']],
        ], 201);
    }

    public function update(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:individuals,id'
        ]);

        $individual = Individual::findOrFail($request->id);

        $validated = $request->validate([
            'type' => 'nullable|string',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'national_id' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'place_of_birth' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date',
            'Shirt_number' => 'nullable|integer',
            'email' => 'nullable|email|max:255',
            'position' => 'nullable|string|max:255',
            'preferred_foot' => 'nullable|string|in:يمين,يسار,كلتاهما',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:255',
            'national_id_document' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'medical_certificate' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'insurance_document' => 'nullable|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'status' => 'nullable|string|in:active,inactive,suspended',
            'team_id' => 'nullable|exists:teams,id',
            'added_by' => 'nullable|exists:users,id',
            'photo' => 'nullable|file|mimes:jpeg,png,jpg,gif,svg,webp,heic,heif|max:5120',
            // Other documents: each a name and its file; and (editing) the ones taken off
            'extra_documents' => 'sometimes|array',
            'extra_documents.*.name' => 'required|string|max:255',
            'extra_documents.*.file' => 'required|file|mimes:pdf,jpeg,png,jpg,webp|max:5120',
            'remove_documents' => 'sometimes|array',
            'remove_documents.*' => 'integer',
            // A new password for the member's account (from a role's window); empty: unchanged
            'password' => 'nullable|string|min:6|max:50',
        ]);
        $password = $validated['password'] ?? null;
        unset($validated['extra_documents'], $validated['remove_documents'], $validated['password']);

        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo')->store('photos', 'public');
        }

        if ($request->hasFile('national_id_document')) {
            $validated['national_id_document'] = $request->file('national_id_document')->store('documents', 'public');
        }

        if ($request->hasFile('medical_certificate')) {
            $validated['medical_certificate'] = $request->file('medical_certificate')->store('documents', 'public');
        }

        if ($request->hasFile('insurance_document')) {
            $validated['insurance_document'] = $request->file('insurance_document')->store('documents', 'public');
        }

        if (array_key_exists('email', $validated) && MemberAccount::emailTaken($validated['email'], $individual)) {
            return response()->json(['message' => 'هذا البريد الإلكتروني مستعمل في حساب مستخدم آخر'], 422);
        }

        DB::transaction(function () use ($individual, $validated, $request, $password) {
            $individual->update($validated);
            $this->saveDocuments($individual, $request);
            // The account follows the member's name and email (and is created for members added before accounts)
            $account = MemberAccount::sync($individual);
            if ($password) {
                $account['user']->setPasswordWithCopy($password);
                $account['user']->save();
            }
        });

        return response()->json(['message' => 'Individual updated successfully', 'individual' => $individual->fresh(['team', 'documents'])]);
    }

    /** The member's other documents: the new ones (a name and a file each) stored, the removed ones deleted */
    private function saveDocuments(Individual $individual, Request $request): void
    {
        foreach ((array) $request->input('extra_documents', []) as $i => $doc) {
            $file = $request->file("extra_documents.$i.file");
            if (!$file) {
                continue;
            }
            $individual->documents()->create([
                'name' => trim((string) ($doc['name'] ?? '')) ?: 'وثيقة',
                'file' => $file->store('documents', 'public'),
            ]);
        }
        $remove = array_map('intval', (array) $request->input('remove_documents', []));
        if ($remove) {
            $individual->documents()->whereIn('id', $remove)->get()->each(function ($doc) {
                Storage::disk('public')->delete($doc->file);
                $doc->delete();
            });
        }
    }

    public function destroy(Request $request)
    {
        $request->validate(['id' => 'required|exists:individuals,id']);
        
        $individual = Individual::findOrFail($request->id);
        $userId = $individual->user_id;
        $individual->delete();

        // The member's account goes too (kept, unlinked, when deleting it would lose history)
        $accountKept = MemberAccount::deleteFor($userId, $request->user());

        return response()->json(['message' => 'Individual deleted successfully', 'account_kept' => $accountKept]);
    }

    public function printInternalSystem(Request $request)
    {
        $request->validate(['id' => 'required|exists:individuals,id']);
        
        $individual = Individual::findOrFail($request->id);
        $individual->is_internal_system_printed = true;
        $individual->save();

        return response()->json(['message' => 'Individual internal system printed successfully', 'individual' => $individual]);
    }
}

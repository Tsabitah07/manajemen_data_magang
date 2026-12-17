<?php

namespace App\Http\Controllers;

use App\Http\Requests\internApplication\storeRequest;
use App\Models\Internship;
use App\Models\InternshipApplication;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class InternshipApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = InternshipApplication::query()->with(['internship', 'student.studentProfile']);

        if ($user->role === 'student') {
            $query->where('student_id', $user->id);
        } elseif ($user->role === 'campus-unit') {
            $query->whereHas('internship', function ($internshipQuery) use ($user) {
                $internshipQuery->where('campus_unit_id', $user->id);
            });
        }

        if ($request->query('id') !== null) {
            $query->whereKey($request->query('id'));
        }

        if ($request->query('internship_id') !== null) {
            $query->where('internship_id', $request->query('internship_id'));
        }

        $applications = $query->latest()->get();
        if ($request->query('id') !== null && $applications->isEmpty()) {
            return response()->json(['message' => 'Internship application not found'], 404);
        }

        return response()->json([
            'message' => 'Internship applications retrieved successfully',
            'data' => $applications,
        ]);
    }

    public function store(storeRequest $request): JsonResponse
    {
        $validatedData = $request->validated();
        $student = $request->user();
        $cvPath = null;

        $internship = Internship::query()->findOrFail($validatedData['internship_id']);
        $request->validate([
            'cv' => [
                $internship->cv_required ? 'required' : 'nullable',
                'file',
                'mimes:pdf,doc,docx',
                'max:2048',
            ],
        ]);

        if (! $internship->is_open) {
            return response()->json(['message' => 'Pendaftaran untuk lowongan ini sudah ditutup.'], 422);
        }

        try {
            $application = DB::transaction(function () use ($request, $validatedData, $student, &$cvPath) {
                $internship = Internship::query()
                    ->whereKey($validatedData['internship_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $internship->is_open) {
                    throw new \RuntimeException('Pendaftaran untuk lowongan ini sudah ditutup.');
                }

                $alreadyApplied = InternshipApplication::query()
                    ->where('internship_id', $internship->id)
                    ->where('student_id', $student->id)
                    ->exists();

                if ($alreadyApplied) {
                    throw new \RuntimeException('Kamu sudah mengajukan lamaran untuk lowongan ini.');
                }

                if ($request->hasFile('cv')) {
                    $cvPath = $request->file('cv')->store('cvs', 'local');
                    $validatedData['cv'] = $cvPath;
                }

                return InternshipApplication::create([
                    'internship_id' => $internship->id,
                    'student_id' => $student->id,
                    'cv' => $validatedData['cv'] ?? null,
                    'status' => 'waiting',
                ])->load(['internship', 'student']);
            });
        } catch (\RuntimeException $exception) {
            if ($cvPath) {
                Storage::disk('local')->delete($cvPath);
            }

            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (QueryException $exception) {
            if ($cvPath) {
                Storage::disk('local')->delete($cvPath);
            }

            return response()->json([
                'message' => 'Kamu sudah mengajukan lamaran untuk lowongan ini.',
            ], 422);
        } catch (\Throwable $exception) {
            if ($cvPath) {
                Storage::disk('local')->delete($cvPath);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Intern application successfully submitted',
            'data' => $application,
        ], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validatedData = $request->validate([
            'id' => ['required', 'integer'],
            'status' => [
                'required',
                Rule::in($request->user()->role === 'campus-unit'
                    ? ['accepted', 'rejected', 'cancelled']
                    : ['cancelled']),
            ],
        ]);

        $query = InternshipApplication::query()->whereKey($validatedData['id']);
        if ($request->user()->role === 'student') {
            $query->where('student_id', $request->user()->id)->where('status', 'waiting');
        } else {
            $query->whereHas('internship', function ($internshipQuery) use ($request) {
                $internshipQuery->where('campus_unit_id', $request->user()->id);
            });
        }

        $application = $query->first();
        if (! $application) {
            return response()->json(['message' => 'Internship application not found'], 404);
        }

        if ($application->status !== 'waiting') {
            return response()->json(['message' => 'Lamaran yang sudah diputuskan tidak dapat diubah.'], 422);
        }

        if ($validatedData['status'] === 'accepted') {
            try {
                $application = DB::transaction(function () use ($application, $validatedData) {
                    $lockedApplication = InternshipApplication::query()
                        ->whereKey($application->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedApplication->status !== 'waiting') {
                        throw new \RuntimeException('Lamaran yang sudah diputuskan tidak dapat diubah.');
                    }

                    $internship = Internship::query()
                        ->whereKey($lockedApplication->internship_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $acceptedCount = InternshipApplication::query()
                        ->where('internship_id', $internship->id)
                        ->where('status', 'accepted')
                        ->count();

                    if ($acceptedCount >= $internship->quota) {
                        throw new \RuntimeException('Kuota lowongan ini sudah penuh.');
                    }

                    $lockedApplication->update(['status' => $validatedData['status']]);

                    return $lockedApplication;
                });
            } catch (\RuntimeException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
        } else {
            $application->update(['status' => $validatedData['status']]);
        }

        return response()->json([
            'message' => 'Intern application successfully updated',
            'data' => $application->load(['internship', 'student']),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validatedData = $request->validate(['id' => ['required', 'integer']]);
        $application = InternshipApplication::query()
            ->whereKey($validatedData['id'])
            ->where('student_id', $request->user()->id)
            ->where('status', 'waiting')
            ->first();

        if (! $application) {
            return response()->json(['message' => 'Internship application not found'], 404);
        }

        if ($application->cv) {
            Storage::disk('local')->delete($application->cv);
        }

        $application->delete();

        return response()->json(['message' => 'Application deleted successfully']);
    }

    public function downloadCv(Request $request, int $id)
    {
        $user = $request->user();
        $application = InternshipApplication::query()
            ->with('internship')
            ->findOrFail($id);

        $authorized = $application->student_id === $user->id
            || ($user->role === 'campus-unit'
                && $application->internship
                && $application->internship->campus_unit_id === $user->id);

        if (! $authorized) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (! $application->cv || ! Storage::disk('local')->exists($application->cv)) {
            return response()->json(['message' => 'CV tidak ditemukan'], 404);
        }

        return response()->download(
            Storage::disk('local')->path($application->cv),
            basename($application->cv),
        );
    }
}

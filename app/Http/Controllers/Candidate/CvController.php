<?php

namespace App\Http\Controllers\Candidate;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\UploadCvRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvController extends Controller
{
    private \App\Contracts\FileScannerInterface $scanner;
    private \Illuminate\Contracts\Filesystem\Filesystem $disk;

    public function __construct(\App\Contracts\FileScannerInterface $scanner)
    {
        $this->scanner = $scanner;
        $this->disk    = Storage::disk('local');
    }

    public function upload(UploadCvRequest $request): JsonResponse
    {
        $file = $request->file('cv');

        if (! $this->scanner->scan($file)) {
            return response()->json([
                'message' => 'الملف غير صالح أو غير آمن.',
            ], 422);
        }

        $user    = Auth::user();
        $profile = $user->candidateProfile()->firstOrCreate(['user_id' => $user->id]);

        $oldCv = $profile->attachments()
            ->where('type', 'cv')
            ->first();

        $path = 'cvs/' . Str::uuid() . '.pdf';

        try {
            $this->disk->put($path, $file->getContent());
        } catch (\Throwable) {
            return response()->json(['message' => 'تعذر حفظ الملف. حاول مرة أخرى.'], 500);
        }

        try {
            $attachment = new Attachment();
            $attachment->attachable_type = CandidateProfile::class;
            $attachment->attachable_id   = $profile->id;
            $attachment->type            = 'cv';
            $attachment->disk            = 'local';
            $attachment->path            = $path;
            $attachment->original_name   = $file->getClientOriginalName();
            $attachment->mime_type       = $file->getMimeType();
            $attachment->size            = $file->getSize();
            $attachment->save();
        } catch (\Throwable) {
            $this->disk->delete($path);
            return response()->json(['message' => 'تعذر حفظ بيانات الملف.'], 500);
        }

        if ($oldCv) {
            $this->disk->delete($oldCv->path);
            $oldCv->delete();
        }

        return response()->json([
            'message'    => 'تم رفع السيرة الذاتية بنجاح.',
            'attachment' => new AttachmentResource($attachment),
        ], 201);
    }

    public function download(): StreamedResponse|JsonResponse
    {
        $user = Auth::user();

        $profileId = request()->query('profile_id');

        if ($profileId) {
            $profile = CandidateProfile::find($profileId);

            if (! $profile || ! $this->canAccess($user, $profile)) {
                return response()->json(['message' => 'لا يمكنك الوصول إلى هذه السيرة الذاتية.'], 403);
            }
        } else {
            $profile = $user->candidateProfile;

            if (! $profile || $user->role !== UserRole::Candidate) {
                return response()->json(['message' => 'الملف الشخصي غير موجود.'], 404);
            }
        }

        $cv = $profile->attachments()
            ->where('type', 'cv')
            ->first();

        if (! $cv) {
            return response()->json(['message' => 'لا توجد سيرة ذاتية مرفوعة.'], 404);
        }

        return $this->disk->download($cv->path, $cv->original_name, [
            'Content-Type' => $cv->mime_type,
        ]);
    }

    private function canAccess(User $user, CandidateProfile $profile): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->role !== UserRole::Company) {
            return false;
        }

        $companyIds = $user->companies()->pluck('companies.id');

        if ($companyIds->isEmpty()) {
            return false;
        }

        return $profile->applications()
            ->whereIn('status', ['submitted', 'reviewing', 'interview', 'accepted'])
            ->whereHas('jobListing', fn($q) => $q->whereIn('company_id', $companyIds))
            ->exists();
    }
}

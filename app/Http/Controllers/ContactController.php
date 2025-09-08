<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;

class ContactController extends Controller
{
    /**
     * Store a new contact submission
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validatedData = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255',
                'phone' => 'nullable|string|max:20',
                'subject' => 'nullable|string|max:255',
                'message' => 'required|string|max:5000',
            ]);

            $contact = Contact::create($validatedData);

            // TODO: Add email notification logic here
            // Mail::to('hello@opparestaurant.com')->send(new ContactFormSubmission($contact));

            return response()->json([
                'success' => true,
                'message' => 'Thank you for contacting us! We\'ll get back to you within 24 hours. 연락해 주셔서 감사합니다!',
                'data' => [
                    'id' => $contact->id,
                    'submitted_at' => $contact->created_at->toISOString(),
                ]
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Please check your input and try again. 입력 정보를 확인해 주세요.',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Contact form submission error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again later. 오류가 발생했습니다. 나중에 다시 시도해 주세요.',
            ], 500);
        }
    }

    /**
     * Get contact submissions (admin only)
     */
    public function index(Request $request): JsonResponse
    {
        $contacts = Contact::recent()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $contacts
        ]);
    }

    /**
     * Get a specific contact submission (admin only)
     */
    public function show(Contact $contact): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $contact
        ]);
    }

    /**
     * Get today's contact submissions count
     */
    public function todayCount(): JsonResponse
    {
        $count = Contact::today()->count();

        return response()->json([
            'success' => true,
            'data' => [
                'count' => $count,
                'date' => today()->format('Y-m-d')
            ]
        ]);
    }
}
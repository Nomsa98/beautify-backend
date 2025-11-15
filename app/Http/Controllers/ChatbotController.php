<?php

namespace App\Http\Controllers;

use App\Services\ChatbotService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class ChatbotController extends Controller
{
    protected $chatbotService;

    public function __construct(ChatbotService $chatbotService)
    {
        $this->middleware(['auth:sanctum', 'check.license']);
        $this->chatbotService = $chatbotService;
    }

    /**
     * Handle chatbot conversation
     */
    public function chat(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid input',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $message = $request->input('message');

        $response = $this->chatbotService->chat($message, $user);

        return response()->json($response);
    }

    /**
     * Get chatbot welcome message and suggestions
     */
    public function welcome(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user->roles->pluck('name')->first() ?? 'Customer';
        $tenantName = $user->tenant->name ?? 'Salon';

        $welcomeMessage = $this->getWelcomeMessage($role, $tenantName);
        $suggestions = $this->getWelcomeSuggestions($role);

        return response()->json([
            'success' => true,
            'message' => $welcomeMessage,
            'suggestions' => $suggestions,
            'quickActions' => $this->getWelcomeQuickActions($role)
        ]);
    }

    private function getWelcomeMessage(string $role, string $tenantName): string
    {
        switch ($role) {
            case 'Owner':
                return "Welcome to BeautyBot! I'm here to help you manage {$tenantName}. I can assist with staff management, service setup, appointment scheduling, and business analytics. What would you like to know?";
            
            case 'Manager':
                return "Hi there! I'm BeautyBot, your salon management assistant for {$tenantName}. I can help you with appointment management, staff scheduling, and daily operations. How can I assist you today?";
            
            case 'Staff':
                return "Hello! I'm BeautyBot. I'm here to help you with your appointments, client information, and daily tasks at {$tenantName}. What do you need help with?";
            
            case 'Customer':
                return "Welcome to {$tenantName}! I'm BeautyBot, your personal beauty assistant. I can help you book appointments, explore our services, and answer any questions about your salon experience. How can I help you today?";
            
            default:
                return "Welcome to {$tenantName}! I'm BeautyBot, and I'm here to help you with information about our services, booking appointments, and answering any questions you might have. What would you like to know?";
        }
    }

    private function getWelcomeSuggestions(string $role): array
    {
        switch ($role) {
            case 'Owner':
                return [
                    "Show me today's business overview",
                    "How do I add new staff members?",
                    "What are this month's top services?",
                    "How do I set up service promotions?"
                ];
            
            case 'Manager':
                return [
                    "Show me today's appointment schedule",
                    "How do I assign staff to appointments?",
                    "How do I handle appointment cancellations?",
                    "What reports can I access?"
                ];
            
            case 'Staff':
                return [
                    "Show me my appointments for today",
                    "How do I update appointment status?",
                    "How do I view client information?",
                    "What should I do if a client is late?"
                ];
            
            case 'Customer':
                return [
                    "How do I book an appointment?",
                    "What services do you offer?",
                    "Can I see my upcoming appointments?",
                    "Are there any current promotions?"
                ];
            
            default:
                return [
                    "What services are available?",
                    "How do I make a booking?",
                    "What are your operating hours?",
                    "Do you offer any promotions?"
                ];
        }
    }

    private function getWelcomeQuickActions(string $role): array
    {
        switch ($role) {
            case 'Owner':
                return [
                    ['label' => 'View Dashboard', 'action' => 'navigate:/dashboard', 'icon' => 'chart'],
                    ['label' => 'Manage Staff', 'action' => 'navigate:/users', 'icon' => 'users'],
                    ['label' => 'View Reports', 'action' => 'navigate:/reports', 'icon' => 'file-text'],
                    ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash']
                ];
            
            case 'Manager':
                return [
                    ['label' => 'Today\'s Schedule', 'action' => 'navigate:/appointments', 'icon' => 'calendar'],
                    ['label' => 'Manage Services', 'action' => 'navigate:/services', 'icon' => 'scissors'],
                    ['label' => 'View Reports', 'action' => 'navigate:/reports', 'icon' => 'file-text'],
                    ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash']
                ];
            
            case 'Staff':
                return [
                    ['label' => 'My Schedule', 'action' => 'navigate:/appointments', 'icon' => 'calendar'],
                    ['label' => 'Update Status', 'action' => 'How do I update appointment status?', 'icon' => 'check'],
                    ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash']
                ];
            
            case 'Customer':
                return [
                    ['label' => 'Book Appointment', 'action' => 'navigate:/services-marketplace', 'icon' => 'calendar-plus'],
                    ['label' => 'My Bookings', 'action' => 'navigate:/customer/bookings', 'icon' => 'list'],
                    ['label' => 'Browse Services', 'action' => 'navigate:/services-marketplace', 'icon' => 'search'],
                    ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash']
                ];
            
            default:
                return [
                    ['label' => 'View Services', 'action' => 'navigate:/services-marketplace', 'icon' => 'list'],
                    ['label' => 'Book Now', 'action' => 'navigate:/services-marketplace', 'icon' => 'calendar'],
                    ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash']
                ];
        }
    }
}

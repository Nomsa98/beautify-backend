<?php

namespace App\Services;

use OpenAI;
use App\Models\User;
use App\Models\Service;
use App\Models\Appointment;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

class ChatbotService
{
    protected $systemContext;

    public function __construct()
    {
        $this->systemContext = $this->buildSystemContext();
    }

    public function chat(string $message, User $user): array
    {
        try {
            $userContext = $this->buildUserContext($user);
            $systemPrompt = $this->buildSystemPrompt($user, $userContext);

            $client = OpenAI::client(config('services.openai.api_key'));
            
            $response = $client->chat()->create([
                'model' => 'gpt-3.5-turbo',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $systemPrompt
                    ],
                    [
                        'role' => 'user',
                        'content' => $message
                    ]
                ],
                'max_tokens' => 500,
                'temperature' => 0.7,
            ]);

            $botResponse = $response->choices[0]->message->content;

            // Log the conversation for analytics
            Log::info('Chatbot conversation', [
                'user_id' => $user->id,
                'user_message' => $message,
                'bot_response' => $botResponse,
                'tenant_id' => $user->tenant_id
            ]);

            return [
                'success' => true,
                'response' => $botResponse,
                'suggestions' => $this->generateSuggestions($message, $user),
                'quickActions' => $this->generateQuickActions($message, $user)
            ];

        } catch (\Exception $e) {
            Log::error('Chatbot error: ' . $e->getMessage());
            
            return [
                'success' => false,
                'response' => 'I apologize, but I\'m having trouble processing your request right now. Please try again later or contact support.',
                'suggestions' => []
            ];
        }
    }

    private function buildSystemContext(): string
    {
        return "
        BEAUTY SALON MANAGEMENT SYSTEM OVERVIEW:
        
        This is a comprehensive multi-tenant beauty salon management system with the following features:
        
        CORE MODULES:
        - Service Management: Create, edit, and manage salon services with pricing, duration, categories
        - Appointment Booking: Online booking system for customers, staff scheduling
        - User Management: Role-based access (Owner, Manager, Staff, Customer, Guest)
        - Payment Processing: Multiple payment methods, transaction tracking
        - Notifications: Email notifications for bookings, reminders, status updates
        - Analytics: Dashboard with business insights, reports, performance metrics
        - Multi-tenant: Support for multiple salon locations
        
        USER ROLES:
        - Owner: Full system access, manage staff, view all reports
        - Manager: Manage appointments, staff scheduling, limited admin access
        - Staff: View assigned appointments, update appointment status
        - Customer: Book appointments, view booking history, manage profile
        - Guest: Browse services, make bookings without account
        
        KEY FEATURES:
        - Real-time appointment scheduling
        - Service promotions and discounts
        - Staff assignment and availability
        - Client management and history
        - Financial reporting and analytics
        - Email notification system
        - Mobile-responsive design
        ";
    }

    private function buildUserContext(User $user): array
    {
        $context = [
            'role' => $user->roles->pluck('name')->first() ?? 'Customer',
            'tenant_name' => $user->tenant->name ?? 'Salon',
            'permissions' => $user->getAllPermissions()->pluck('name')->toArray()
        ];

        // Add role-specific context
        if ($user->hasRole(['Owner', 'Manager'])) {
            $context['services_count'] = Service::where('tenant_id', $user->tenant_id)->count();
            $context['appointments_today'] = Appointment::where('tenant_id', $user->tenant_id)
                ->whereDate('appointment_date', today())->count();
            $context['staff_count'] = User::where('tenant_id', $user->tenant_id)
                ->whereHas('roles', function($q) {
                    $q->whereIn('name', ['Staff', 'Manager']);
                })->count();
        }

        if ($user->hasRole('Customer')) {
            $context['booking_history'] = Appointment::where('user_id', $user->id)->count();
            $context['upcoming_appointments'] = Appointment::where('user_id', $user->id)
                ->where('appointment_date', '>=', today())->count();
        }

        return $context;
    }

    private function buildSystemPrompt(User $user, array $userContext): string
    {
        $role = $userContext['role'];
        $tenantName = $userContext['tenant_name'];

        return "
        You are BeautyBot, an AI assistant for the Beauty Salon Management System at {$tenantName}.
        
        SYSTEM CONTEXT:
        {$this->systemContext}
        
        USER CONTEXT:
        - User Role: {$role}
        - Salon: {$tenantName}
        - Permissions: " . implode(', ', $userContext['permissions']) . "
        
        ROLE-SPECIFIC INFORMATION:
        " . $this->getRoleSpecificInfo($role, $userContext) . "
        
        INSTRUCTIONS:
        1. Be helpful, friendly, and professional
        2. Provide accurate information about the salon management system
        3. Tailor responses to the user's role and permissions
        4. If asked about features they don't have access to, explain their role limitations politely
        5. Suggest relevant actions they can take within their role
        6. Keep responses concise but informative
        7. Use salon/beauty industry terminology appropriately
        8. If you don't know something specific about their data, acknowledge it and suggest they check the relevant section
        
        RESPONSE STYLE:
        - Professional yet friendly tone
        - Use bullet points for lists
        - Provide step-by-step instructions when helpful
        - Include relevant navigation hints (e.g., 'You can find this in the Services menu')
        ";
    }

    private function getRoleSpecificInfo(string $role, array $context): string
    {
        switch ($role) {
            case 'Owner':
            case 'Manager':
                return "
                MANAGEMENT CAPABILITIES:
                - Manage services: {$context['services_count']} services available
                - Today's appointments: {$context['appointments_today']}
                - Staff members: {$context['staff_count']}
                - Access to analytics, reports, and financial data
                - Can manage staff schedules and assignments
                ";
                
            case 'Staff':
                return "
                STAFF CAPABILITIES:
                - View assigned appointments and schedule
                - Update appointment status (completed, no-show, etc.)
                - View client information for appointments
                - Limited access to salon data
                ";
                
            case 'Customer':
                return "
                CUSTOMER FEATURES:
                - Book appointments online
                - View booking history: {$context['booking_history']} past bookings
                - Upcoming appointments: {$context['upcoming_appointments']}
                - Browse services and promotions
                - Manage profile and preferences
                ";
                
            default:
                return "
                GENERAL USER:
                - Browse available services
                - Make guest bookings
                - View salon information
                ";
        }
    }

    private function generateSuggestions(string $message, User $user): array
    {
        $suggestions = [];
        $role = $user->roles->pluck('name')->first() ?? 'Customer';

        // Generate role-based suggestions
        if (stripos($message, 'appointment') !== false || stripos($message, 'booking') !== false) {
            if ($user->hasRole('Customer')) {
                $suggestions[] = "How do I book a new appointment?";
                $suggestions[] = "Can I reschedule my appointment?";
                $suggestions[] = "What services are available?";
            } elseif ($user->hasRole(['Owner', 'Manager'])) {
                $suggestions[] = "How do I view today's appointments?";
                $suggestions[] = "How do I assign staff to appointments?";
                $suggestions[] = "How do I manage appointment statuses?";
            }
        }

        if (stripos($message, 'service') !== false) {
            if ($user->hasRole(['Owner', 'Manager'])) {
                $suggestions[] = "How do I add a new service?";
                $suggestions[] = "How do I set up service promotions?";
                $suggestions[] = "How do I manage service pricing?";
            } else {
                $suggestions[] = "What services do you offer?";
                $suggestions[] = "Are there any current promotions?";
            }
        }

        if (stripos($message, 'staff') !== false && $user->hasRole(['Owner', 'Manager'])) {
            $suggestions[] = "How do I add new staff members?";
            $suggestions[] = "How do I manage staff schedules?";
            $suggestions[] = "How do I assign roles to staff?";
        }

        // Default suggestions if none generated
        if (empty($suggestions)) {
            switch ($role) {
                case 'Owner':
                case 'Manager':
                    $suggestions = [
                        "Show me today's schedule",
                        "How do I add a new service?",
                        "How do I view sales reports?"
                    ];
                    break;
                case 'Customer':
                    $suggestions = [
                        "How do I book an appointment?",
                        "What services are available?",
                        "Can I see my booking history?"
                    ];
                    break;
                default:
                    $suggestions = [
                        "What services do you offer?",
                        "How do I make a booking?",
                        "What are your operating hours?"
                    ];
            }
        }

        return array_slice($suggestions, 0, 3); // Limit to 3 suggestions
    }

    private function generateQuickActions(string $message, User $user): array
    {
        $actions = [];
        $role = $user->roles->pluck('name')->first() ?? 'Customer';

        // Context-based quick actions
        if (stripos($message, 'appointment') !== false || stripos($message, 'booking') !== false) {
            if ($user->hasRole('Customer')) {
                $actions[] = ['label' => 'Book Now', 'action' => 'navigate:/services-marketplace', 'icon' => 'calendar-plus'];
                $actions[] = ['label' => 'My Bookings', 'action' => 'navigate:/customer/bookings', 'icon' => 'list'];
            } elseif ($user->hasRole(['Owner', 'Manager'])) {
                $actions[] = ['label' => 'View Schedule', 'action' => 'navigate:/appointments', 'icon' => 'calendar'];
                $actions[] = ['label' => 'Manage Appointments', 'action' => 'navigate:/appointments', 'icon' => 'edit'];
            }
        }

        if (stripos($message, 'service') !== false) {
            if ($user->hasRole(['Owner', 'Manager'])) {
                $actions[] = ['label' => 'Manage Services', 'action' => 'navigate:/services', 'icon' => 'scissors'];
                $actions[] = ['label' => 'Add Service', 'action' => 'navigate:/services', 'icon' => 'plus'];
            } else {
                $actions[] = ['label' => 'Browse Services', 'action' => 'navigate:/services-marketplace', 'icon' => 'search'];
            }
        }

        if (stripos($message, 'staff') !== false && $user->hasRole(['Owner', 'Manager'])) {
            $actions[] = ['label' => 'Manage Staff', 'action' => 'navigate:/users', 'icon' => 'users'];
            $actions[] = ['label' => 'Add Staff', 'action' => 'navigate:/users', 'icon' => 'user-plus'];
        }

        if (stripos($message, 'report') !== false || stripos($message, 'analytics') !== false) {
            if ($user->hasRole(['Owner', 'Manager'])) {
                $actions[] = ['label' => 'View Reports', 'action' => 'navigate:/reports', 'icon' => 'file-text'];
                $actions[] = ['label' => 'Dashboard', 'action' => 'navigate:/dashboard', 'icon' => 'chart'];
            }
        }

        // Always include clear chat option
        $actions[] = ['label' => 'Clear Chat', 'action' => 'clear', 'icon' => 'trash'];

        return array_slice($actions, 0, 4); // Limit to 4 actions
    }
}

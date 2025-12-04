<?php

// app/Http/Controllers/ChatController.php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\AIAssistantService;

class ChatController extends Controller
{
    public function __construct(
        private AIAssistantService $aiService
    ) {}

    /**
     * Show the chat interface
     */
    public function index()
    {
        $messages = ChatMessage::forUser(auth()->id())
            ->limit(50)
            ->get()
            ->values();

        return view('chat.index', compact('messages'));
    }

    /**
     * Send a message to the AI assistant
     */
    public function sendMessage(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        try {
            $response = $this->aiService->chat(
                auth()->id(),
                $request->message
            );

            return response()->json([
                'success' => true,
                'message' => $response['message'],
                'id' => $response['id'],
            ]);
        } catch (\Exception $e) {
            Log::error('Chat error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Sorry, something went wrong. Please try again.',
            ], 500);
        }
    }

    /**
     * Get chat history
     */
    public function history()
    {
        $messages = ChatMessage::forUser(auth()->id())
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'messages' => $messages,
        ]);
    }

    /**
     * Clear chat history
     */
    public function clearHistory()
    {
        ChatMessage::forUser(auth()->id())->delete();

        return response()->json([
            'success' => true,
            'message' => 'Chat history cleared',
        ]);
    }
}

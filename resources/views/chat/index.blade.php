{{-- resources/views/chat/index.blade.php --}}

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>AI Task Assistant</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-50">
    <div class="min-h-screen flex flex-col">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="max-w-4xl mx-auto px-4 py-4 flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 bg-indigo-600 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z">
                            </path>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-xl font-semibold text-gray-900">AI Task Assistant</h1>
                        <p class="text-sm text-gray-500">Your intelligent task helper</p>
                    </div>
                </div>
                <button onclick="clearHistory()"
                    class="text-sm text-gray-600 hover:text-gray-900 px-3 py-1 rounded-md hover:bg-gray-100">
                    Clear History
                </button>
            </div>
        </header>

        <!-- Chat Messages -->
        <main id="chatScroll" class="flex-1 overflow-y-auto">
            <div class="max-w-4xl mx-auto px-4 py-6">
                <div id="messages" class="space-y-4">
                    @forelse($messages as $message)
                    <div class="message {{ $message->role }}-message">
                        @if($message->role === 'user')
                        <!-- User Message -->
                        <div class="flex justify-end">
                            <div class="max-w-xs lg:max-w-md xl:max-w-lg">
                                <div class="bg-indigo-600 text-white rounded-2xl rounded-tr-sm px-4 py-2.5 shadow-sm">
                                    <p class="text-sm whitespace-pre-wrap">{{ $message->content }}</p>
                                </div>
                                <p class="text-xs text-gray-500 mt-1 text-right">{{ $message->created_at->format('g:i
                                    A') }}</p>
                            </div>
                        </div>
                        @else
                        <!-- Assistant Message -->
                        <div class="flex justify-start">
                            <div class="max-w-xs lg:max-w-md xl:max-w-lg">
                                <div class="flex items-start space-x-2">
                                    <div
                                        class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center flex-shrink-0 mt-1">
                                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z">
                                            </path>
                                        </svg>
                                    </div>
                                    <div>
                                        <div
                                            class="bg-white border border-gray-200 rounded-2xl rounded-tl-sm px-4 py-2.5 shadow-sm">
                                            <p class="text-sm text-gray-800 whitespace-pre-wrap">{{ $message->content }}
                                            </p>
                                        </div>
                                        <p class="text-xs text-gray-500 mt-1">{{ $message->created_at->format('g:i A')
                                            }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                    @empty
                    <div class="text-center py-12">
                        <div class="w-16 h-16 bg-indigo-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <svg class="w-8 h-8 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z">
                                </path>
                            </svg>
                        </div>
                        <h3 class="text-lg font-medium text-gray-900 mb-2">Start a conversation</h3>
                        <p class="text-sm text-gray-500 mb-4">Ask me to help you with your tasks!</p>
                        <div class="flex flex-wrap gap-2 justify-center">
                            <button onclick="quickMessage('Show me all my tasks')"
                                class="px-3 py-1.5 bg-white border border-gray-200 rounded-full text-sm text-gray-700 hover:bg-gray-50">
                                Show my tasks
                            </button>
                            <button onclick="quickMessage('Create a task to review project proposal')"
                                class="px-3 py-1.5 bg-white border border-gray-200 rounded-full text-sm text-gray-700 hover:bg-gray-50">
                                Create a task
                            </button>
                            <button onclick="quickMessage('What should I focus on today?')"
                                class="px-3 py-1.5 bg-white border border-gray-200 rounded-full text-sm text-gray-700 hover:bg-gray-50">
                                Daily overview
                            </button>
                        </div>
                    </div>
                    @endforelse

                </div>
                <!-- Loading indicator -->
                <div id="loading" class="hidden flex justify-start">
                    <div class="flex items-start space-x-2">
                        <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center flex-shrink-0">
                            <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z">
                                </path>
                            </svg>
                        </div>
                        <div class="bg-white border border-gray-200 rounded-2xl rounded-tl-sm px-4 py-2.5 shadow-sm">
                            <div class="flex space-x-1">
                                <div class="w-2 h-2 bg-gray-400 rounded-full animate-bounce"></div>
                                <div class="w-2 h-2 bg-gray-400 rounded-full animate-bounce"
                                    style="animation-delay: 0.1s"></div>
                                <div class="w-2 h-2 bg-gray-400 rounded-full animate-bounce"
                                    style="animation-delay: 0.2s"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Input Area -->
        <footer class="bg-white border-t">
            <div class="max-w-4xl mx-auto px-4 py-4">
                <form id="chatForm" class="flex space-x-3">
                    <input type="text" id="messageInput" placeholder="Ask me anything about your tasks..."
                        class="flex-1 px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                        autocomplete="off">
                    <button type="submit"
                        class="px-6 py-3 bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-colors disabled:bg-gray-300 disabled:cursor-not-allowed"
                        id="sendButton">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                        </svg>
                    </button>
                </form>
                <p class="text-xs text-gray-500 text-center mt-2">
                    Powered by Google Gemini AI • Your data is stored securely
                </p>
            </div>
        </footer>
    </div>

    <script>
        const messagesContainer = document.getElementById('messages');
        const chatForm = document.getElementById('chatForm');
        const messageInput = document.getElementById('messageInput');
        const sendButton = document.getElementById('sendButton');
        const loading = document.getElementById('loading');

        // Auto-scroll to bottom
        function scrollToBottom() {
            window.scrollTo({
                top: document.body.scrollHeight,
                behavior: 'smooth'
            });
        }

        // Send message
        chatForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const message = messageInput.value.trim();

            if (!message) return;

            // Disable input
            messageInput.disabled = true;
            sendButton.disabled = true;

            // Add user message to UI
            addMessage(message, 'user');
            messageInput.value = '';

            // Show loading
            loading.classList.remove('hidden');
            scrollToBottom();

            try {
                const response = await fetch('{{ route('chat.send') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ message })
                });

                const data = await response.json();

                // Hide loading
                loading.classList.add('hidden');

                if (data.success) {
                    // Add assistant response
                    addMessage(data.message, 'assistant');
                } else {
                    addMessage('Sorry, something went wrong. Please try again.', 'assistant');
                }
            } catch (error) {
                loading.classList.add('hidden');
                addMessage('Sorry, I couldn\'t connect. Please check your internet connection.', 'assistant');
            }

            // Re-enable input
            messageInput.disabled = false;
            sendButton.disabled = false;
            messageInput.focus();
            scrollToBottom();
        });

        // Add message to UI
        function addMessage(content, role) {
            const now = new Date();
            const time = now.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

            let messageHTML;
            if (role === 'user') {
                messageHTML = `
                    <div class="message user-message">
                        <div class="flex justify-end">
                            <div class="max-w-xs lg:max-w-md xl:max-w-lg">
                                <div class="bg-indigo-600 text-white rounded-2xl rounded-tr-sm px-4 py-2.5 shadow-sm">
                                    <p class="text-sm whitespace-pre-wrap">${escapeHtml(content)}</p>
                                </div>
                                <p class="text-xs text-gray-500 mt-1 text-right">${time}</p>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                messageHTML = `
                    <div class="message assistant-message">
                        <div class="flex justify-start">
                            <div class="max-w-xs lg:max-w-md xl:max-w-lg">
                                <div class="flex items-start space-x-2">
                                    <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center flex-shrink-0 mt-1">
                                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"></path>
                                        </svg>
                                    </div>
                                    <div>
                                        <div class="bg-white border border-gray-200 rounded-2xl rounded-tl-sm px-4 py-2.5 shadow-sm">
                                            <p class="text-sm text-gray-800 whitespace-pre-wrap">${escapeHtml(content)}</p>
                                        </div>
                                        <p class="text-xs text-gray-500 mt-1">${time}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }

            messagesContainer.insertAdjacentHTML('beforeend', messageHTML);
        }

        // Quick message shortcuts
        function quickMessage(message) {
            messageInput.value = message;
            chatForm.dispatchEvent(new Event('submit'));
        }

        // Clear history
        async function clearHistory() {
            if (!confirm('Are you sure you want to clear your chat history?')) return;

            try {
                await fetch('{{ route('chat.clear') }}', {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                location.reload();
            } catch (error) {
                alert('Failed to clear history');
            }
        }

        // Escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Focus input on load
        messageInput.focus();

        // Initial scroll
        setTimeout(scrollToBottom, 100);
    </script>
</body>

</html>
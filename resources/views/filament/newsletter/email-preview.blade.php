{{--
    An email shown inside a panel dialog. The mail is a whole HTML document of
    its own, so it sits in a frame: its styles cannot leak into the panel, and
    the sandbox keeps anything in it from running.
--}}
<div class="space-y-3">
    @isset($subject)
        <p class="text-sm text-gray-600 dark:text-gray-300">
            <span class="font-semibold text-gray-950 dark:text-white">Subject:</span> {{ $subject }}
        </p>
    @endisset
    <iframe srcdoc="{{ $html }}" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Email preview"
            style="width:100%; height:70vh; border:1px solid rgba(0,0,0,.1); border-radius:12px; background:#eef1f6;"></iframe>
    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $note ?? 'A preview: nothing is sent. Links open the live site.' }}</p>
</div>

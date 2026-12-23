<x-layouts.guest title="File too large">
    <div class="card">
        <p>That upload is larger than this server accepts ({{ \App\Support\TaskFlow\UploadLimit::label() }} at most). Nothing was saved. Go back and choose a smaller file. The site operator can raise <code>upload_max_filesize</code> and <code>post_max_size</code> in PHP's settings.</p>
    </div>
</x-layouts.guest>

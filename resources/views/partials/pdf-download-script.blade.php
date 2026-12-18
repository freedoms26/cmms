{{-- PDF endpoints here answer with JSON {filename, content: base64}, not a raw
     application/pdf response, so download managers that hook network responses
     (e.g. IDM) never hijack them. This rebuilds the file client-side. --}}
<script>
    window.downloadPdfFromJson ??= async function (button, url) {
        const originalHtml = button.innerHTML;
        button.disabled = true;
        button.textContent = 'Generating...';

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });

            if (!response.ok) {
                if (response.redirected) {
                    window.location.href = response.url;
                    return;
                }
                throw new Error('PDF generation failed');
            }

            const data = await response.json();
            const byteChars = atob(data.content);
            const bytes = new Uint8Array(byteChars.length);
            for (let i = 0; i < byteChars.length; i++) {
                bytes[i] = byteChars.charCodeAt(i);
            }
            const blobUrl = window.URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));

            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = data.filename || 'document.pdf';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(blobUrl);
        } catch (error) {
            alert('Failed to export PDF. Please try again.');
        } finally {
            button.disabled = false;
            button.innerHTML = originalHtml;
        }
    };
</script>

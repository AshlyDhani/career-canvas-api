/**
 * Draws a vacancy's PDF notice into the job page (components/job-flyer.blade.php).
 *
 * Councils and banks publish many vacancies as a PDF. A phone browser will not
 * show a PDF inside a page, it downloads it, so the pages are drawn onto
 * canvases with pdf.js instead. The library is large, so it is only fetched
 * when a job really has a PDF and its block is about to scroll into view. If
 * anything fails the "Open the PDF" button beside the viewer still works.
 *
 * The "legacy" build of pdf.js is used on purpose: it runs on the older Android
 * browsers a lot of our readers have.
 */
const viewers = document.querySelectorAll('[data-pdf-viewer]');

async function draw(holder) {
    const status = holder.querySelector('[data-pdf-status]');
    const pages = holder.querySelector('[data-pdf-pages]');
    const maxPages = Number(holder.dataset.pdfMaxPages) || 6;
    const title = holder.dataset.pdfTitle || 'Vacancy notice';

    try {
        const [pdfjs, worker] = await Promise.all([
            import('pdfjs-dist/legacy/build/pdf.mjs'),
            import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
        ]);

        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

        const pdf = await pdfjs.getDocument({ url: holder.dataset.pdfViewer }).promise;
        const count = Math.min(pdf.numPages, maxPages);
        const width = Math.max(pages.clientWidth, 280);
        // Sharp on a phone screen without drawing more pixels than it can use.
        const density = Math.min(window.devicePixelRatio || 1, 2);

        for (let number = 1; number <= count; number++) {
            const page = await pdf.getPage(number);
            const natural = page.getViewport({ scale: 1 });
            const viewport = page.getViewport({ scale: (width / natural.width) * density });

            const canvas = document.createElement('canvas');
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            canvas.className = 'block h-auto w-full rounded-lg border border-border/70 bg-white';
            canvas.setAttribute('role', 'img');
            canvas.setAttribute('aria-label', `${title}: page ${number} of ${pdf.numPages}`);
            pages.appendChild(canvas);

            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

            // The first page is up: stop saying "loading".
            status?.remove();
        }

        if (pdf.numPages > count) {
            const more = document.createElement('p');
            more.className = 'px-2 py-3 text-center text-sm text-muted-foreground';
            more.textContent = `Showing ${count} of ${pdf.numPages} pages. Open the PDF for the rest.`;
            pages.appendChild(more);
        }
    } catch (error) {
        if (status) {
            status.textContent = 'The notice could not be shown here. Use "Open the PDF" above to read it.';
        }
    }
}

if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    draw(entry.target);
                }
            });
        },
        { rootMargin: '300px' },
    );

    viewers.forEach((holder) => observer.observe(holder));
} else {
    viewers.forEach(draw);
}

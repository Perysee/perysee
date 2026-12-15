# 019. PDF documents drawn by the Core, without a library, and attached when an e-mail leaves

Status: proposed

## Context

Agencies send their clients a monthly report in the brand of the client (`client-reports`), and Pro instances send weekly or monthly reports by e-mail (`scheduled-reports`). Until 0.22 a report was an A4 web page ("Save as PDF" in the browser): the client had to open a link, and the e-mail carried no document. The Core runs on shared hosting: no Chrome, no wkhtmltopdf, no Node, often no extension beyond the usual ones. A PDF library (dompdf, TCPDF) would be a new dependency, heavy in memory, and modules cannot bring their own: the archive of a module takes no `.ttf` or `.afm` file and no Composer autoloader (ADR 005). The outgoing mail queue keeps a JSON payload of at most 64 KiB and ruled attachments out (ADR 016).

## Decision

**The Core writes PDF itself (`App\Modules\Reports\Pdf`, internal).** `PdfWriter` writes PDF 1.4 with compressed streams: A4 pages, text in the two standard fonts every reader carries (Helvetica and Helvetica-Bold, WinAnsiEncoding: French and the languages written in Latin letters, anything else becomes "?"), lines, rectangles, polylines and raster images with a soft mask for transparency. `PdfFonts` holds the Adobe widths of both fonts to wrap, shorten and right-align text. `PdfImage` reads PNG, JPEG, WebP or GIF through GD, scaled to 600 pixels at most; without GD, or for an SVG, there is no image. `PdfLayout` draws the blocks of a document: the cover (logo or brand name, title, subtitle, site), each block moved to the next page rather than cut when it fits on one, a footer with the brand and the page number.

**The printable document is also a PDF (`ModuleApi::PDF_SINCE = '0.23.0'`).** `PrintDocument` keeps its blocks as data and draws them either as the A4 page or as a PDF, so both say the same things in the same order. `pdf()` returns the file, `pdfResponse($filename, $download)` serves it (`application/pdf`, a file name reduced to letters, digits, dots and dashes, `X-Robots-Tag: noindex`, no cache, nothing that runs), `pdfAttachment($filename)` returns a mail attachment.

**Logo.** A brand may give `logo_file`: a path on the local disk inside its module's own folder (`modules/<id>/…`). `ModuleExtensions::brandLogoFile()` reads it (1 MiB at most) and refuses any other path. A brand without it, or with an SVG logo, shows its name in the accent colour, as the web page does without a logo.

**Attachments (amends ADR 016).** A queued e-mail still stores only its JSON payload. Its Mailable, rebuilt from the payload when the e-mail leaves, may return `PrintDocument::pdfAttachment()` from `attachments()`: the PDF is drawn at each attempt from a reference in the payload (the id of a frozen report), never stored in the queue. When the drawing fails or the file passes `PrintDocument::MAX_ATTACHMENT_BYTES` (2 MiB), the attachment is left out, the failure is logged, and the e-mail leaves with its link.

## Consequences

- No dependency, no font file, no extension beyond GD for images and zlib, which every supported host has.
- Text outside WinAnsi (Greek, Cyrillic, CJK, emoji) prints as "?": a comment typed in such a script is legible on the web page only. Embedding a font would lift this and is left for later.
- The PDF is close to the web page but not identical: fixed fonts and sizes, at most four key figures a row, the first column of a table at half the width.
- A report attached to a retried e-mail is drawn again; its frozen content makes it the same document.

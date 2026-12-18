# Retained Khritov templates, 16 December 2026

The two DOCX layouts retain the supplied paragraph/run styles, numbering,
section geometry, headers, footers and images. Tracked changes are accepted;
review marks and author metadata are removed. Runtime fills only the date
and, for replacement orders, the prior order's date and external number.

The XLSX retains the supplied table, merged headers, widths, fonts and signature
rows. Example object/person data and author metadata are removed. Runtime clones
the styled data row, inserts current facts and uses start + days - 1. Printing
uses A4 landscape, one page wide, with repeated two-row column headings.

Fira Sans regular/bold are redistributed under the SIL OFL license in `deploy/dependencies/fonts/OFL.txt`.
LibreOffice and QPDF are runtime dependencies; conversion uses a unique
private profile and temporary directory per request, and a bounded timeout.

The previously accepted grammatical correction «на Объекте, указанному» →
«на Объекте, указанном» is applied across the retained text runs; styles stay intact.

The empty signature-service marker «ВставитьЭП» is cleared; its place and the signer block remain unchanged.

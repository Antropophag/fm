# Issue339 — delivery record

Task: https://github.com/Antropophag/fm/issues/339. Base94b244a1500ff94ac6450a8e77ac19a291035502. Dedicated worktree fmonitor-2-issue-339-photo-limits. Root authors contract/tests; executor and independent reviewer gpt-5.6-luna/low, explicitly authorized by owner21.12.2026. No historical gate exceptions inherited.

Bounded correction of established photo behavior, with sensitive concurrency/resource handling: planner selects reviews and CI. Contract [PHOTO-CAPACITY-001](../../specs/PHOTO-CAPACITY-001.md). Verification input photo-capacity-339-verification.json. Evidence outside Git at ~/.local/share/fmonitor-2/issue-339-evidence and delivery-harness. No production writes, archive transfer, checklist mutations, merge/deploy.

Design assessment in progress: GD uses5bytes/pixel estimate + target8bytes/pixel +8MiB, hard96MiB; PHP256MiB, FPM16 children.64MP cannot pass unchanged renderer. Resource method must be measured before implementation.

Impacts: no schema/frontier migration or backup/restore/data conversion; existing bytes/history preserved. Runtime decoder dependencies and both runtime/test image recipes must agree. Existing HTTP permissions unchanged. UI/offline and verification inventory are in scope. Full local suite prohibited; exact-source CI pending. No approval/GREEN claimed.

## Resource decision before implementation
Debian Bookworm libvips experiment (private issue-339-evidence/vips-*.log): real6048×8064 JPEG0.22s/40928KiB RSS;64MP PNG0.70s/69368KiB;WebP0.14s/36128KiB. Progressive64MP JPEG fails512MiB AS but succeeds768MiB AS0.41s/225960KiB RSS. Parallel PNG+WebP succeeded in768MiB container. Choose libvips only for raster outside existing GD96MiB estimate; shared-cache single decoder,768MiB AS/CPU10s/wall15s/output8MiB. GD budget not raised; output remains640px with small-raster EXIF transform. Fresh originals preserved. [libvips thumbnail documentation](https://www.libvips.org/API/8.17/ctor.Image.thumbnail.html) explains decoder-level shrink-on-load; measured bounds, not this general description, decide deployment.
Hardware Android/iPhone memory is UNKNOWN; browser393px scenario is emulation and is reported as such, never hardware evidence. No hardware/device access supplied. Runtime/test/focused recipes must install libvips-tools plus existing util-linux; missing decoder fails safely.

## Gate3 correction disposition
First independent review requested6 corrections. Address complete bucket matrix, terminal queue statuses, ordinary-section gallery identity, bounded isolated generator and progressive/concurrent render scenarios, malformed/oversize formats, per-file failure/retry. Preserve10 ephemeral unsaved recovery safety (restore existing test),150 durable active/pending separately. No production implementation before approved Gate3.

## Authorship and fixture correction
Root authors all contracts/tests. Production authors: /root/decode_assessment (server/renderer), /root/client_executor (browser/assets and dependency recipes), both gpt-5.6-luna/low. Independent /root/reviewer approved corrected Gate3; original six findings retained in reviews/tests/PHOTO-CAPACITY-001.md.
Linux generator qualification found GD PNG/WebP encoding exceeds384MiB even though separate from measured renderer. PNG now streams rows; JPEG/WebP synthetic generation runs in isolated child with640MiB PHP,1GiB AS,20s CPU/25s wall,40MiB output; its limits do not apply to production decoding. All three fixture types successfully generated in a768MiB container. Renderer tests use unchanged768MiB AS/256MiB PHP and one decoder. Thumbnail test gets the existing integration profile because /usr/bin/vips and Linuxprlimit are runtime dependencies; this adds no verification bypass.

## Focused integration corrections
HTTP contention observed through two private-database PROCESSLIST queries waiting at FOR UPDATE while the fixture holds the case row; this MariaDB exposed both blocked queries as Statistics and no INNODB_LOCK_WAITS rows. Post-release exact results remain oneaccepted/onePHOTO_LIMIT_REACHED, counts/revisions audited. All0..7 bucket scenarios passed. Existing general-photo overflow fixture moved from color101 (now among150 accepted hashes) to211 to remain distinct; no production dedupe expectation changed.
Client preparation additionally covers16000×1 input,8×2 no-upscale and exact smallPNG passthrough. Resize options use validated EXIF display dimensions; latePNG/WebP metadata is read within compressed40MiB cap afterheaderguard. Root broadened tests after catching unconditional heightresize and post-resize passthrough mistakes; finalreview covers these corrections and bounded fixture/consumer profile delta.
No live originals/checklist state changed. Mistaken similarly named clean worktree used by client executor was restored by that executor removing only its own edits; all candidate work resides in issue-339-photo-limits.

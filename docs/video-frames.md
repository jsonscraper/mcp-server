# Server-side Instagram and TikTok frames

The maintained unified MCP server exposes `instagram_extract_video_frames` and
`tiktok_extract_video_frames`. They use the existing product authorization and
normal API quota, resolve one post, download its video on the server and return
JPEG bytes as MCP `content` image blocks (`type`, `mimeType`, base64 `data`).
This follows the [MCP tool content specification](https://modelcontextprotocol.io/specification/2025-06-18/server/tools).
The client does not need to download or decode the MP4 itself. Actual display
and model access to images depend on the MCP client's image-content support.

Examples of `tools/call` parameters:

```json
{"name":"instagram_extract_video_frames","arguments":{"media_code":"SHORTCODE","frame_count":6}}
```

```json
{"name":"tiktok_extract_video_frames","arguments":{"url":"https://www.tiktok.com/@account/video/1234567890","timestamps":[0,2.5,5]}}
```

```json
{"name":"tiktok_extract_video_frames","arguments":{"video_id":"1234567890","frame_count":8,"detect_scene_changes":true}}
```

Supply exactly one identifier or public post URL. Instagram identifiers are
`media_code`; TikTok identifiers are `video_id`. Direct CDN URLs are not tool
inputs. Explicit timestamps are seconds and cannot be combined with frame_count
or scene detection. Otherwise frame_count defaults to 6 (maximum 12).

Uniform selection uses the midpoint of each equal time interval. Scene selection
returns the initial frame followed by up to frame_count minus one detected cuts,
using FFmpeg's scene score threshold 0.3. It can return fewer frames when fewer
cuts exist. Returned times are requested seek positions in the video; they are
not a claim of frame-perfect presentation timestamps. No image-only or carousel
post is silently substituted with a different post or thumbnail.

## Runtime and limits

Install `/usr/bin/ffmpeg` and `/usr/bin/ffprobe` on the MCP application host.
The PHP-FPM user needs `proc_open`, cURL with HTTPS and a writable system temp
directory. Allow outbound HTTPS/DNS to the platform CDN hosts. No new secrets,
OAuth scopes, Composer packages or database tables are required.

Inputs are limited to 100 MiB, 300 seconds and 4096 pixels per side. Output
images fit within 960 × 960 without upscaling or changing aspect ratio; the
combined base64 image payload is limited to 6 MiB. Download has a 15-second
budget; decoding has individual process limits and a shared 35-second deadline
after the source API response. Failed or oversized inputs return an error.

Only recognized platform video fields on approved CDN hosts are accepted.
Each redirect is revalidated, DNS answers must be public IPv4 addresses, and
cURL pins the validated address while verifying TLS for the original host.
No license is forwarded to CDNs. Signed URLs remain intact. FFmpeg receives
only the downloaded local file, allows only local-file I/O and accepts only
the MOV/MP4 and Matroska/WebM demuxer families. Process arguments bypass a shell.

## Storage

There is no persistent video/frame cache. Each call uses a private random
directory under the system temp directory, mode 0700. The downloaded video and
JPEGs are deleted in a finally block on success or exception, after the response
has been assembled in memory. Repeated calls download and decode again. The
existing source API may independently cache its post metadata. The MCP client's
copy of returned images is governed by that client's retention behavior.

A hard worker kill, host crash or power loss can bypass PHP cleanup. For hosts
using a persistent temp directory, configure the host's normal temporary-file
cleanup policy for stale `jsonscraper-frames-*` directories. This is crash
recovery housekeeping, not a media-cache TTL.

## Verification and rollout

Run `php tests/video-frames.php` from the package root. The test generates
a real three-scene MP4, exercises both platform envelopes, decodes JPEG output,
checks scene timing, validation, authorization and cleanup. It uses no live
licenses or platform downloads.

Deploy the changed PHP files and invalidate the host’s PHP opcode cache or
restart its MCP worker using the host’s normal deployment procedure. Refresh the MCP tool catalog in the
client. Verify an authorized public video from each platform through the hosted
MCP client, including actual image visibility. Offline tests do not establish
CDN reachability or client image support on the production host.

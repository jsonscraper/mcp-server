# 0.4.1

- Add current Instagram hashtag media and place search tools.
- Keep existing Instagram tool names and document the current search, comment and follower responses. Reject retired cursors before making an API request.
- Report HTTP 410 as a retired endpoint.

# 0.4.0

- Add `instagram_extract_video_frames` and `tiktok_extract_video_frames`.
- Return inline MCP JPEG image blocks for server-side visual analysis.
- Support uniform sampling, explicit timestamps and scene-change detection.
- Bound downloads/decoding, validate CDN redirects and delete temporary media.
- Document FFmpeg requirements and ChatGPT tool-catalog refresh.
- Keep client plugin manifests at 1.1.4: their server connection is unchanged.

# 0.3.7

- Add `mcp_download_url` for downloading images, video and audio as files.
- Route media previews through the shared CORS proxy.
- Document preview and download links for all data tools.

# 0.3.6

- Document 40 curated localized workflows and direct invocation from MCP clients.
- Add a responsive MCP announcement with desktop/mobile and light/dark variants.
- Update the Composer installation example for this release.
- The ChatGPT and Claude client plugins remain at version 1.1.4; their unchanged installation archives are included.

**Full changelog:** [0.3.5...0.3.6](https://github.com/jsonscraper/mcp-server/compare/0.3.5...0.3.6)


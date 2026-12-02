# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-02

### Added
- Hybrid keyword + vector search for storefront quick search on OpenSearch (k-NN plugin, lucene HNSW, cosine).
- Embedding providers: Ollama (self-hosted), OpenAI and Google Gemini, with an encrypted API key.
- Product text from name, descriptions, categories and chosen attributes; re-embedded only when it changes.
- Ranking rescaled per search against the best match (Semantic Weight, Relevance Window), Minimum Similarity
  to skip AI for unrelated searches, candidates outside the window never added to results.
- Safety: keyword-only search when the provider fails (3-second timeout at search time, 1-minute pause after a
  failure) or when the index has no vector field yet.
- Admin page (Marketing > SEO & Search > AI Semantic Search): setup status, coverage per store view, side-by-side
  keyword vs AI comparison, embed button.
- CLI `meetmage:semantic:embed [--all] [--limit] [--no-reindex]` and `meetmage:semantic:compare`; cron every
  15 minutes.

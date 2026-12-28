<?php

declare(strict_types=1);

namespace Filmstills;

/**
 * Types of the answers, for PHPStan and editors. Generated from openapi.json by scripts/generate.php: do not edit.
 *
 * @phpstan-type Episode array{season: int, episode: int}
 * @phpstan-type ShotFilm array{id: string, slug: string, title: string|null, original_title: string|null, year: int|null, directors: list<string>, cinematographers: list<string>, url: string}
 * @phpstan-type Shot array{id: string, time: int|float, timecode: string, episode: Episode|null, width: int, height: int, aspect: int|float, shot: string, light: string, colors: list<string>|null, faces: int, has_preview: bool, url: string, thumbnail_url: string, preview_url: string|null, shot_seconds: int|float|null, clip_seconds: int|float|null, film: ShotFilm|null, placeholder?: bool}
 * @phpstan-type FoundShot array{id: string, score: int|float, time: int|float, timecode: string, episode: Episode|null, width: int, height: int, aspect: int|float, shot: string, light: string, colors: list<string>|null, faces: int, has_preview: bool, url: string, thumbnail_url: string, preview_url: string|null, shot_seconds: int|float|null, clip_seconds: int|float|null, film: ShotFilm|null}
 * @phpstan-type ShotDetails array{id: string, time: int|float, timecode: string, episode: Episode|null, width: int, height: int, aspect: int|float, shot: string, light: string, colors: list<string>|null, faces: int, has_preview: bool, url: string, thumbnail_url: string, preview_url: string|null, shot_seconds: int|float|null, clip_seconds: int|float|null, film: ShotFilm|null, neighbors: array{prev: string|null, next: string|null}, people?: list<Face>|null, people_note?: string}
 * @phpstan-type Face array{face: string, box: array{x: int|float, y: int|float, w: int|float, h: int|float}, named: bool, person?: array{name: string, url: string}|null, character?: string|null}
 * @phpstan-type SearchResults array{data: list<FoundShot>, next_cursor: string|null, query: array{text: string, lang: string|null}, actor?: array{name: string, slug: string, url: string}, actor_note?: string}
 * @phpstan-type ImageSearchResults array{data: list<FoundShot>, similar_to?: string}
 * @phpstan-type SimilarShots array{data: list<FoundShot>}
 * @phpstan-type Line array{text: string, time: int|float, end: int|float|null, timecode: string, episode: Episode|null, film: ShotFilm|null, frame: Shot}
 * @phpstan-type Lines array{data: list<Line>, next_cursor: string|null}
 * @phpstan-type ImageLink array{id: string, width: int, height: int, format: string, url: string, expires_at: string|null}
 * @phpstan-type Clip array{id: string, frame_id: string, format: string, status: string, start: int|float|null, end: int|float|null, duration: int|float|null, has_audio: bool|null, size: int|null, url: string|null, expires_at: string|null, error: string|null}
 * @phpstan-type ClipAnswer array{clip: Clip}
 * @phpstan-type CatalogFilm array{id: string, slug: string, title: string|null, original_title: string|null, year: int|null, directors: list<string>, cinematographers: list<string>, url: string, kind: string, frames: int|null}
 * @phpstan-type Films array{data: list<CatalogFilm>, next_cursor: string|null, total: int|null}
 * @phpstan-type Film array{id: string, slug: string, title: string|null, original_title: string|null, year: int|null, directors: list<string>, cinematographers: list<string>, url: string, kind: string, frames: int|null, countries: list<string>, imdb_id: string|null, stats: array{frames: int|null, duration: int|float|null, average_shot_length: int|float|null, aspect: int|float|null, closeup_share: int|float|null, low_key_share: int|float|null}, palette: list<string>|null, poster_url: string|null}
 * @phpstan-type FilmShots array{film: FilmOfShots, data: list<Shot>, next_cursor: string|null, actor?: array{name: string, slug: string, url: string}, actor_note?: string, total?: int|null}
 * @phpstan-type FilmOfShots array{id: string, slug: string, title: string|null, original_title: string|null, year: int|null, directors: list<string>, cinematographers: list<string>, url: string, kind?: string, frames?: int|null}
 * @phpstan-type SavedShot array{id: string, saved_at: string|null, added_to_folder_at?: string, removed: bool, time: int|float, timecode: string, width: int, height: int, aspect: int|float, shot: string|null, has_preview: bool, url: string|null, thumbnail_url: string|null, preview_url: string|null, film: array{id: string|null, slug: string|null, title: string|null, url: string|null}, folders: list<array{id: int, name: string}>}
 * @phpstan-type SavedShots array{data: list<SavedShot>, next_cursor: string|null, total: int, folder?: Folder}
 * @phpstan-type RemovedShot array{id: string, saved: bool}
 * @phpstan-type Folder array{id: int, name: string, count: int, url: string, created_at: string|null, last_added_at: string|null}
 * @phpstan-type Folders array{data: list<Folder>}
 * @phpstan-type DeletedFolder array{id: int, deleted: bool}
 * @phpstan-type AccountLimits array{plan: string, limits: array{calls: Limit, searches: Limit, image_and_dialogue_searches: Limit, downloads: DownloadLimit, clips: Limit}}
 * @phpstan-type Limit array{used: int, limit: int|null, remaining: int|null, period: string|null, resets_at: string|null}
 * @phpstan-type DownloadLimit array{used: int, limit: int|null, remaining: int|null, period: string|null, resets_at: string|null, max_width: int|null}
 */
final class Types
{
    public const API_VERSION = '1.10.1';
}

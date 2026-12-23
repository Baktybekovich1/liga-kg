"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import { formatTime } from "@/lib/format";
import type { Dict } from "@/lib/i18n";
import type { Game, VenueRef } from "@/lib/types";
import { RefereeLinkBox } from "./RefereeLinkBox";
import { GalleryUpload } from "./GalleryUpload";
import { SocialImageSheet } from "@/components/admin/social/SocialImageSheet";
import { BottomSheet, Button, Choice, ErrorBox, Field, Select, Stepper, TextInput, WarningBox } from "@/components/ui/controls";

const STATUSES: Game["status"][] = ["scheduled", "live", "finished", "postponed", "cancelled", "forfeit"];

/**
 * Tap on a game → this sheet: date, time, venue, status, score.
 * Changing an existing result asks for a reason (goes to the audit log). Conflicts come back as warnings.
 */
export function GameSheet({
  game,
  venues,
  t,
  onClose,
  onSaved,
  onAddVenue,
  protocolHref,
}: {
  game: Game;
  venues: VenueRef[];
  t: Dict;
  onClose: () => void;
  onSaved: (g: Game) => void;
  onAddVenue: (name: string) => Promise<VenueRef>;
  protocolHref?: string;
}) {
  const tr = useTr();
  const [date, setDate] = useState(game.date?.slice(0, 10) ?? "");
  const [time, setTime] = useState(formatTime(game.time) ?? "");
  const [venueId, setVenueId] = useState<number | "">(game.venue?.id ?? "");
  const [status, setStatus] = useState(game.status);
  const [score1, setScore1] = useState(game.score1 ?? 0);
  const [score2, setScore2] = useState(game.score2 ?? 0);
  const [withPenalties, setWithPenalties] = useState(game.penalties1 !== null);
  const [pen1, setPen1] = useState(game.penalties1 ?? 0);
  const [pen2, setPen2] = useState(game.penalties2 ?? 0);
  const [forfeitSide, setForfeitSide] = useState<1 | 2>((game.forfeitLoserSide as 1 | 2) ?? 2);
  const [videoUrl, setVideoUrl] = useState(game.videoUrl ?? "");
  const [reason, setReason] = useState("");
  const [warnings, setWarnings] = useState<string[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [social, setSocial] = useState(false);

  const name1 = game.team1?.name ?? game.placeholder1 ?? "?";
  const name2 = game.team2?.name ?? game.placeholder2 ?? "?";
  const withScore = status === "live" || status === "finished";
  const hadResult = game.score1 !== null && game.score2 !== null;
  const scoreChanged =
    withScore &&
    (score1 !== game.score1 ||
      score2 !== game.score2 ||
      (withPenalties ? pen1 : null) !== game.penalties1 ||
      (withPenalties ? pen2 : null) !== game.penalties2);
  const needsReason = hadResult && (scoreChanged || status === "forfeit");

  async function save() {
    setBusy(true);
    setError(null);
    try {
      const body: Record<string, unknown> = {
        date: date || null,
        time: time || null,
        venue: venueId ? `/api/venues/${venueId}` : null,
        status,
        videoUrl: videoUrl || null,
      };
      if (withScore) {
        Object.assign(body, {
          score1,
          score2,
          penalties1: withPenalties ? pen1 : null,
          penalties2: withPenalties ? pen2 : null,
          forfeitLoserSide: null,
        });
      }
      if (status === "forfeit") body.forfeitLoserSide = forfeitSide;
      const saved = await api<Game>(`/api/games/${game.id}`, { method: "PATCH", body, reason: reason || undefined });
      setWarnings(saved.warnings ?? []);
      onSaved(saved);
      if (!saved.warnings?.length) onClose();
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  async function addVenue() {
    const name = prompt(tr("Название площадки"));
    if (!name) return;
    const v = await onAddVenue(name);
    setVenueId(v.id);
  }

  return (
    <BottomSheet open onClose={onClose} title={`${name1} — ${name2}`}>
      <div className="space-y-4">
        {game.team1 && game.team2 && protocolHref && <RefereeLinkBox gameId={game.id} protocolHref={protocolHref} />}
        {game.team1 && game.team2 && (
          <div className="grid grid-cols-2 gap-2">
            <Button type="button" variant="secondary" onClick={() => setSocial(true)}>
              Instagram
            </Button>
            <GalleryUpload endpoint={`/api/games/${game.id}/photos`} />
          </div>
        )}
        {social && <SocialImageSheet kinds={hadResult ? ["result", "announcement"] : ["announcement"]} targetId={game.id} onClose={() => setSocial(false)} />}
        <div className="grid grid-cols-2 gap-3">
          <Field label={tr("Дата")}>
            <TextInput type="date" value={date} onChange={(e) => setDate(e.target.value)} />
          </Field>
          <Field label={tr("Время")}>
            <TextInput type="time" value={time} onChange={(e) => setTime(e.target.value)} />
          </Field>
        </div>
        <Field label={tr("Площадка")}>
          <div className="flex gap-2">
            <Select value={venueId} onChange={(e) => setVenueId(e.target.value ? Number(e.target.value) : "")}>
              <option value="">{game.effectiveVenue && !game.venue ? `${tr("По умолчанию тура")}: ${game.effectiveVenue.name}` : tr("Не указана")}</option>
              {venues.map((v) => (
                <option key={v.id} value={v.id}>
                  {v.name}
                </option>
              ))}
            </Select>
            <Button type="button" variant="secondary" onClick={addVenue} aria-label={tr("Добавить площадку")}>
              +
            </Button>
          </div>
        </Field>

        <Field label={tr("Статус")}>
          <Select value={status} onChange={(e) => setStatus(e.target.value as Game["status"])}>
            {STATUSES.map((s) => (
              <option key={s} value={s}>
                {t.status[s]}
              </option>
            ))}
          </Select>
        </Field>

        {withScore && game.team1 && game.team2 && (
          <div className="space-y-2">
            <Stepper label={name1} value={score1} max={99} onChange={setScore1} />
            <Stepper label={name2} value={score2} max={99} onChange={setScore2} />
            {game.bracketSlot !== null && (
              <>
                <Choice
                  value={withPenalties ? 1 : 0}
                  onChange={(v) => setWithPenalties(v === 1)}
                  options={[
                    { value: 0, label: tr("Без пенальти") },
                    { value: 1, label: tr("Серия пенальти") },
                  ]}
                />
                {withPenalties && (
                  <>
                    <Stepper label={`${tr("Пен.")} ${name1}`} value={pen1} max={30} onChange={setPen1} />
                    <Stepper label={`${tr("Пен.")} ${name2}`} value={pen2} max={30} onChange={setPen2} />
                  </>
                )}
              </>
            )}
          </div>
        )}

        {status === "forfeit" && (
          <Field label={tr("Кто не явился")} hint={tr("Счёт подставится из регламента")}>
            <Choice
              value={forfeitSide}
              onChange={setForfeitSide}
              options={[
                { value: 1, label: name1 },
                { value: 2, label: name2 },
              ]}
            />
          </Field>
        )}

        <Field label={tr("Видео / трансляция")} hint={tr("YouTube встроится на страницу матча")}>
          <TextInput type="url" inputMode="url" value={videoUrl} onChange={(e) => setVideoUrl(e.target.value)} placeholder="https://" />
        </Field>

        {needsReason && (
          <Field label={tr("Причина исправления")} hint={tr("Попадёт в журнал правок")}>
            <TextInput value={reason} onChange={(e) => setReason(e.target.value)} placeholder={tr("Ошибка в протоколе")} />
          </Field>
        )}

        <WarningBox items={warnings} />
        <ErrorBox message={error} />
        <div className="flex gap-2">
          <Button type="button" variant="secondary" className="flex-1" onClick={onClose}>
            {warnings.length ? tr("Готово") : tr("Отмена")}
          </Button>
          <Button type="button" className="flex-[2]" disabled={busy || (needsReason && !reason.trim())} onClick={save}>
            {tr("Сохранить")}
          </Button>
        </div>
      </div>
    </BottomSheet>
  );
}

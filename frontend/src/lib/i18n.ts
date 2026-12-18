// Interface dictionaries. Content (league description, news) has its own optional *Ky fields.
export const locales = ["ru", "ky"] as const;
export type Locale = (typeof locales)[number];
export const defaultLocale: Locale = "ru";

export function isLocale(value: string): value is Locale {
  return (locales as readonly string[]).includes(value);
}

const ru = {
  leagues: "Лиги",
  allLeagues: "Все лиги",
  noLeagues: "Пока нет опубликованных лиг",
  competitions: "Турниры",
  noCompetitions: "Турниров пока нет",
  table: "Таблица",
  calendar: "Календарь",
  rules: "Регламент",
  bracket: "Сетка",
  round: "Тур",
  pos: "#",
  team: "Команда",
  played: "И",
  won: "В",
  drawn: "Н",
  lost: "П",
  goals: "Мячи",
  points: "О",
  live: "идёт матч",
  tba: "дата уточняется",
  vs: "—",
  qualified: "Выход дальше",
  pointsWin: "Очки за победу / ничью / поражение",
  tiebreakers: "При равенстве очков",
  forfeit: "Техническое поражение",
  forfeitNote: "Такой матч не идёт в статистику игроков",
  yellowThreshold: "Дисквалификация за жёлтые",
  redSuspension: "Пропуск за красную",
  matches: "матч(а)",
  playersOnField: "Игроков на поле",
  periods: "Таймы",
  minutes: "мин",
  status: {
    scheduled: "Запланирован",
    live: "Идёт",
    finished: "Завершён",
    postponed: "Перенесён",
    cancelled: "Отменён",
    forfeit: "Техпоражение",
  } as Record<string, string>,
  tiebreaker: {
    head_to_head: "Личные встречи",
    goal_difference: "Разница мячей",
    goals_scored: "Забитые мячи",
    wins: "Победы",
    fewer_goals_conceded: "Меньше пропущенных",
    lots: "Жребий",
  } as Record<string, string>,
  stageType: { round_robin: "Круг", groups: "Группы", playoff: "Плей-офф" } as Record<string, string>,
  admin: "Админка",
  login: "Войти",
  logout: "Выйти",
  username: "Логин",
  password: "Пароль",
  loginError: "Неверный логин или пароль",
};

export type Dict = typeof ru;

const ky: Dict = {
  ...ru,
  leagues: "Лигалар",
  allLeagues: "Бардык лигалар",
  noLeagues: "Азырынча жарыяланган лигалар жок",
  competitions: "Турнирлер",
  noCompetitions: "Азырынча турнирлер жок",
  table: "Таблица",
  calendar: "Календарь",
  rules: "Эреже",
  bracket: "Сетка",
  round: "Тур",
  team: "Команда",
  played: "О",
  won: "Ж",
  drawn: "Т",
  lost: "Ж",
  points: "У",
  live: "оюн жүрүп жатат",
  tba: "күнү такталат",
  qualified: "Кийинки этапка",
  admin: "Админ",
  login: "Кирүү",
  logout: "Чыгуу",
  username: "Логин",
  password: "Сырсөз",
  loginError: "Логин же сырсөз туура эмес",
};

const dictionaries: Record<Locale, Dict> = { ru, ky };

export function getDict(locale: string): Dict {
  return dictionaries[isLocale(locale) ? locale : defaultLocale];
}

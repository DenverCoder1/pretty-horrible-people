const STORAGE_KEY = "cah_lang";
const COOKIE_KEY = "cah_lang";
const SUPPORTED_LOCALES = new Set(["en", "he"]);

const translations = {
  en: {
    languageLabel: "Language",
    skipToContent: "Skip to content",
    primaryNavigation: "Primary",
    brand: "Pretty Horrible People",
    brandLogoAlt: "Home",
    connecting: "Connecting…",
    connected: "Connected",
    reconnecting: "Reconnecting…",
    close: "Close",
    lobbyTitle: "Lobby · Pretty Horrible People",
    cardSetsTitle: "Card Sets · Pretty Horrible People",
    statsTitle: "Server Stats · Pretty Horrible People",
    adminTitle: "Admin · Pretty Horrible People",
    viewCardsTitle: "Browse Cards · Pretty Horrible People",
    lobby: "Lobby",
    cardSets: "Card Sets",
    stats: "Stats",
    admin: "Admin",
    toggleNavigation: "Toggle navigation",
    logOut: "Log out",
    joinLobby: "Join the lobby",
    joinLobbyDescription:
      "Choose a nickname to play. Your session is remembered on this browser.",
    enterLobby: "Enter lobby",
    nicknameHelp:
      "3–30 letters, digits, or underscores. Do not start with a digit.",
    optional: "optional",
    gameLobby: "Game lobby",
    gamesAvailable: "{count} games available",
    refresh: "Refresh",
    createGame: "Create game",
    games: "Games",
    online: "{count} online",
    availableGamesTable: "Available games table",
    availableGames: "Available games",
    id: "ID",
    players: "Players",
    spectators: "Spectators",
    password: "Password",
    showPassword: "Show password",
    cardSetsTable: "Card sets",
    actions: "Actions",
    lobbyChat: "Lobby chat",
    createGameTitle: "Create game",
    cancel: "Cancel",
    cardSetsLegend: "Card sets",
    searchCardSets: "Search card sets",
    addCustomCardSet: "Add a custom card set",
    connectedUsers: "Connected users",
    joinPrivateGame: "Join private game",
    join: "Join",
    noGamesYet: "No games yet. Create the first one.",
    noCardSetsMatch: "No card sets match.",
    notStarted: "Not Started",
    inProgress: "In Progress",
    watch: "Watch",
    noCardSetsFound: "No card sets found.",
    noDescription: "No description.",
    browseCards: "Browse cards",
    openCardSet: "Open card set",
    openCustomDeckJson: "Open custom deck JSON",
    blackCards: "Black cards",
    whiteCards: "White cards",
    cardSetNumber: "Card Set {id}",
    pageNumber: "Page {page}",
    previous: "Previous",
    page: "Page",
    next: "Next",
    cardBrowser: "Card browser",
    cards: "Cards",
    cardType: "Card type",
    backToCardSets: "Back to card sets",
    cardPagination: "Card pagination",
    cardSetsPageTitle: "Card sets",
    cardSetsDescription: "Browse available built-in cards and deck sizes.",
    openLobby: "Open lobby",
    register: "Register",
    serverStats: "Server stats",
    liveActivity: "Live process and multiplayer activity.",
    serverStatistics: "Server statistics",
    gameStatistics: "Game statistics",
    historicalGameActivity: "Recorded game and card activity.",
    gamesPlayedAllTime: "Games played",
    roundsPlayed: "Rounds played",
    gameLog: "Game log",
    gameLogCaption:
      "Games with their start date, host, player count, and decks.",
    startedAt: "Started",
    decks: "Decks",
    roundLog: "Round log",
    roundLogCaption: "Rounds with their black card and submitted white cards.",
    roundNumberLabel: "Round",
    blackCard: "Black card",
    cardStatistics: "White card statistics",
    searchWhiteCards: "Search white cards",
    cardTextOrId: "Card text or ID",
    search: "Search",
    cardStatsCaption: "Database white cards with total play and win counts.",
    whiteCard: "White card",
    timesPlayed: "Times played",
    timesWon: "Times won",
    noCardsPlayed: "No cards played",
    noRecordedGames: "No games have been recorded yet.",
    noRecordedRounds: "No rounds have been recorded yet.",
    noWhiteCardsFound: "No white cards found.",
    pageOfTotal: "Page {page} of {pages} · {total} total",
    users: "Users",
    uptime: "Uptime",
    memory: "Memory",
    hourShort: "{count}h",
    minuteShort: "{count}m",
    administration: "Administration",
    adminDescription:
      "Sign in with the server admin password. Every action is checked by the server.",
    adminSignIn: "Admin sign in",
    adminSignInDescription:
      "Enter the server admin password to view this panel.",
    detectedClientIp: "Detected IP address",
    adminPassword: "Admin password",
    signIn: "Sign in",
    userServerControls: "User and server controls",
    action: "Action",
    kickUser: "Kick user",
    banUser: "Ban user",
    userDetails: "User details",
    toggleVerboseLogging: "Toggle verbose logging",
    reloadCards: "Reload cards",
    verboseLoggingEnabled: "Verbose logging enabled",
    runAction: "Run action",
    serverAnnouncement: "Server announcement",
    broadcastEveryone: "Broadcast to everyone",
    adminActionCompleted: "Admin action completed.",
    announcementSent: "Announcement sent.",
    customDeckValidated: "{name} validated and included in the card sets list.",
    yes: "Yes",
    no: "No",
    default: "Default",
    unknown: "Unknown",
    someone: "Someone",
    server: "Server",
    gamePageTitle: "Game · Pretty Horrible People",
    gameNumber: "Game #",
    hostedBy: "Hosted by",
    loadingGameStatus: "Loading the game status…",
    activityStartWhenReady: "You can start the game when everyone is ready.",
    activityWaitingForHost: "Waiting for {nickname} to start the game…",
    activityJudgeWaitingForPlayers:
      "You are the judge. Waiting for the players to choose their cards.",
    activityPlayersChoosing: "The players are choosing their cards.",
    activityWaitingForOtherPlayers:
      "You have played. Waiting for the other players…",
    activityChooseCards: "Choose cards to play.",
    activityWaitingForNextRound: "Waiting for the next round…",
    waitingForRoundToFinish: "Waiting for the round to finish...",
    activityYouJudging: "You are judging.",
    activityJudgeJudging: "{nickname} is judging.",
    activityWaitingForJudge: "Waiting for the judge to choose a winner…",
    activityYouWonWaiting: "You won the round. Waiting for the next round…",
    activityPlayerWonWaiting:
      "{nickname} won the round. Waiting for the next round…",
    activityPlayerWonGame: "{nickname} won the round and wins the game!",
    activityRoundOverWaiting: "The round is over. Waiting for the next round…",
    startGame: "Start game",
    stopGame: "Stop game",
    leaveGame: "Leave game",
    chatAndScores: "Chat & scores",
    gamePanel: "Game panel",
    round: "Round {round}",
    prompt: "Prompt",
    playedAnswers: "Played answers",
    judgeChoosePlayedAnswer: "Choose an answer below to pick the winner.",
    yourHand: "Your hand",
    playSelected: "Play selected",
    gameOptions: "Game options",
    playerLimit: "Player limit",
    spectatorLimit: "Spectator limit",
    scoreGoal: "Score goal",
    blankCards: "Blank white cards",
    timerMultiplier: "Timer multiplier",
    blankCardsHint:
      "Blank cards allow players to submit custom written answers.",
    blankCardsHintLabel: "About blank cards",
    timerMultiplierHint: "1x means 60 seconds per round.",
    timerMultiplierHintLabel: "About timer multiplier",
    passwordHint: "Leave empty to allow anyone to join.",
    passwordHintLabel: "About game password",
    allowMidGameJoin: "Allow players to join during the game",
    unlimited: "Unlimited",
    hostCanEditOptions: "Only the host can change these options.",
    gameCardSets: "Game card sets",
    hostCanEditCardSets: "Only the host can add or remove card sets.",
    builtInDeckId: "Built-in deck ID",
    cardSetId: "Card set ID",
    coreCardSet: "Core card set",
    selectCoreCardSet: "Select a core card set",
    noCoreCardSetsAvailable: "All core card sets have been added",
    addSet: "Add set",
    presetCardSet: "Preset card set",
    selectPresetCardSet: "Select a preset card set",
    loadPreset: "Load preset",
    customDeckSource: "Custom deck source",
    deckJsonUrlTab: "JSON URL",
    deckJsonUrl: "Deck JSON URL",
    pasteDeckJsonTab: "Paste JSON",
    pasteDeckJson: "Paste deck JSON",
    crcastCodeTab: "CrCast",
    crcastCode: "CrCast code",
    manyDecksCodeTab: "ManyDecks",
    manyDecksCode: "ManyDecks code",
    validateAndAdd: "Validate and add",
    scoreboard: "Scoreboard",
    playerScoresTable: "Player scores table",
    playersAndScores: "Players and scores",
    player: "Player",
    score: "Score",
    status: "Status",
    spectatorLabel: "Spectators",
    gameChat: "Game chat",
    message: "Message",
    send: "Send",
    quickReactions: "Quick reactions",
    reactionWave: "Wave",
    reactionLaugh: "Laugh",
    reactionHeart: "Heart",
    reactionHeartEyes: "Heart eyes",
    reactionShocked: "Shocked",
    reactionSad: "Crying",
    writeYourAnswer: "Write your answer",
    cardText: "Card text",
    play: "Play",
    registerToContinue: "Register to continue",
    nickname: "Nickname",
    identificationCodeOptional: "Identification code (optional)",
    continue: "Continue",
    host: "Host",
    waiting: "Waiting",
    judge: "Judge",
    judging: "Judging",
    playing: "Playing",
    winner: "Winner",
    winningAnswer: "Winning answer",
    spectator: "Spectator",
    waitingForRound: "Waiting for a round to begin…",
    noAnswersSubmitted: "No answers yet.",
    playedWaiting: "You have played your cards. Waiting for the other players…",
    chooseOneCard: "Choose a card to play.",
    chooseCardsInOrder:
      "Choose {count} cards in the order you want them played.",
    selectCardLimit: "You can only select {count} cards.",
    noCardSetsSelected: "No card sets selected.",
    remove: "Remove",
    secondsShort: "{count}s",
    gameOptionsUpdated: "Game options updated.",
    customDeck: "Custom deck",
    deckAdded: "{name} added.",
    hurryUp: "Hurry up—your turn is ending soon!",
    removedForInactivity: "You were removed from the game due to inactivity.",
    judgeLeft: "The judge left; this round was cancelled.",
    judgeSkipped: "The idle judge was skipped.",
    playerSkipped: "{nickname} was skipped.",
    playerRemovedIdle: "{nickname} was removed for idling.",
    whiteDeckReshuffled: "The white card deck was reshuffled.",
    blackDeckReshuffled: "The black card deck was reshuffled.",
    aPlayer: "A player",
    pick: "PICK {count}",
    draw: "DRAW {count}",
    selectPresetRequired: "Select a preset card set.",
    enterDeckSource: "Enter a URL or paste deck JSON.",
    invalidGameUrl: "Invalid game URL.",
    gameDisconnected: "You were disconnected: {reason}.",
    banned: "You have been banned: {reason}",
    disconnectSessionReplaced: "another tab replaced this session",
    sessionReplacedTitle: "Session opened in another tab",
    sessionReplacedDescription:
      "This tab was disconnected because another tab took over the session. Continue in that tab, or reload this tab to take the session back.",
    reloadThisTab: "Reload this tab",
    disconnectPingTimeout: "the connection timed out",
    disconnectIdleTimeout: "inactivity",
    disconnectUnknown: "unknown reason",
    banReason: "an administrator removed you",
    errorAccessDenied: "Access denied.",
    errorAlreadyStarted: "The game has already started.",
    errorAlreadyStopped: "The game has already stopped.",
    errorBadOp: "That operation is not supported.",
    errorBadRequest: "The request was invalid.",
    errorBanned: "Banned.",
    errorCannotJoinAnotherGame: "You cannot join another game.",
    errorCapslock: "Turn off caps lock and try again.",
    errorCustomSetCannotFind: "The custom card set could not be found.",
    errorDoNotHaveCard: "You do not have that card.",
    errorGameFull: "That game is full.",
    errorInvalidCard: "Invalid card.",
    errorInvalidGame: "That game no longer exists.",
    errorInvalidIdCode: "ID code must be 8–100 characters.",
    errorInvalidNick:
      "Nickname must be 3–30 letters, digits, or underscores and cannot start with a digit.",
    errorMessageTooLong: "Message cannot exceed 200 characters.",
    errorNickInUse: "That nickname is already in use.",
    errorNoCardSpecified: "No card was specified.",
    errorNotEnoughCards:
      "The selected card sets do not contain enough cards. Try adding cards or reducing the score goal or player limit.",
    errorNotEnoughPlayers: "At least three players are required to start.",
    errorNotGameHost: "Only the host can do that.",
    errorNotInThatGame: "You are not in that game.",
    errorNotJudge: "Only the judge can choose a winner.",
    errorNotRegistered: "Register before using this feature.",
    errorNotYourTurn: "It is not your turn.",
    errorPlayedAllCards: "You already played all required cards.",
    errorRepeatMessage: "Do not repeat the same message.",
    errorServer: "Something went wrong. Please try again.",
    errorSessionExpired: "Your session expired. Refresh the page.",
    errorTooFast: "You are sending messages too quickly.",
    errorTooManyGames: "The server has reached its game limit.",
    errorTooManyUsers: "The server has reached its user limit.",
    errorWrongPassword: "Incorrect game password.",
    errorInvalidResponse: "The server returned an invalid response.",
    errorMalformedJson: "The server returned malformed data.",
    errorSocketReconnecting:
      "The connection is reconnecting. Try again shortly.",
    errorRequestTimeout: "The request timed out. Try again.",
    errorMissingGameId: "The server did not return a game ID.",
    errorMissingDeckSource: "Enter a URL or paste deck JSON.",
    errorChooseCardSet: "Choose a card set first.",
  },
  he: {
    languageLabel: "שפה",
    lobbyTitle: "לובי · Pretty Horrible People",
    cardSetsTitle: "חבילות קלפים · Pretty Horrible People",
    statsTitle: "סטטיסטיקות שרת · Pretty Horrible People",
    adminTitle: "ניהול · Pretty Horrible People",
    viewCardsTitle: "עיון בקלפים · Pretty Horrible People",
    lobby: "לובי",
    cardSets: "חבילות קלפים",
    stats: "סטטיסטיקות",
    admin: "ניהול",
    toggleNavigation: "פתיחת/סגירת ניווט",
    logOut: "התנתק",
    joinLobby: "הצטרף ללובי",
    joinLobbyDescription: "בחר/י כינוי כדי לשחק. החיבור שלך יישמר בדפדפן.",
    enterLobby: "כניסה ללובי",
    nicknameHelp: "3–30 אותיות, ספרות או קווים תחתונים. אין להתחיל בספרה.",
    optional: "אופציונלי",
    gameLobby: "לובי המשחקים",
    gamesAvailable: "{count} משחקים זמינים",
    refresh: "רענן",
    createGame: "צור משחק",
    games: "משחקים",
    online: "{count} מחוברים",
    availableGamesTable: "טבלת משחקים זמינים",
    availableGames: "משחקים זמינים",
    id: "מזהה",
    players: "שחקנים",
    spectators: "צופים",
    password: "סיסמה",
    showPassword: "הצג סיסמה",
    cardSetsTable: "חבילות קלפים",
    actions: "פעולות",
    lobbyChat: "צ׳אט לובי",
    createGameTitle: "יצירת משחק",
    cancel: "ביטול",
    cardSetsLegend: "חבילות קלפים",
    searchCardSets: "חיפוש חבילות קלפים",
    addCustomCardSet: "הוספת חבילת קלפים מותאמת אישית",
    connectedUsers: "משתמשים מחוברים",
    joinPrivateGame: "הצטרפות למשחק פרטי",
    join: "הצטרף",
    noGamesYet: "עדיין אין משחקים. צור/י את הראשון.",
    noCardSetsMatch: "לא נמצאו חבילות קלפים תואמות.",
    notStarted: "לא התחיל",
    inProgress: "בתהליך",
    watch: "צפה",
    noCardSetsFound: "לא נמצאו חבילות קלפים.",
    noDescription: "אין תיאור.",
    browseCards: "עיין בקלפים",
    openCardSet: "פתח חבילת קלפים",
    openCustomDeckJson: "פתח JSON של חבילה מותאמת",
    blackCards: "קלפים שחורים",
    whiteCards: "קלפים לבנים",
    cardSetNumber: "חבילת קלפים {id}",
    pageNumber: "עמוד {page}",
    previous: "הקודם",
    page: "עמוד",
    next: "הבא",
    cardBrowser: "עיון בקלפים",
    cards: "קלפים",
    cardType: "סוג קלף",
    backToCardSets: "חזרה לחבילות קלפים",
    cardPagination: "ניווט עמודי קלפים",
    cardSetsPageTitle: "חבילות קלפים",
    cardSetsDescription: "עיון בקלפים המובנים ובגודל החבילות.",
    openLobby: "פתיחת הלובי",
    register: "הרשמה",
    serverStats: "סטטיסטיקות שרת",
    liveActivity: "מצב תהליך ופעילות מרובת משתתפים.",
    serverStatistics: "סטטיסטיקות שרת",
    gameStatistics: "סטטיסטיקות משחקים",
    historicalGameActivity: "פעילות משחקים וקלפים שנרשמה.",
    gamesPlayedAllTime: "משחקים ששוחקו",
    roundsPlayed: "סבבים ששוחקו",
    gameLog: "יומן משחקים",
    gameLogCaption: "משחקים עם תאריך ההתחלה, המארח, מספר המשתתפים והחבילות.",
    startedAt: "התחלה",
    decks: "חבילות",
    roundLog: "יומן סבבים",
    roundLogCaption: "סבבים עם הקלף השחור וקלפי התשובה שהוגשו.",
    roundNumberLabel: "סבב",
    blackCard: "קלף שחור",
    cardStatistics: "סטטיסטיקות קלפים לבנים",
    searchWhiteCards: "חיפוש קלפים לבנים",
    cardTextOrId: "טקסט או מזהה קלף",
    search: "חיפוש",
    cardStatsCaption: "קלפים לבנים ממסד הנתונים עם מספרי המשחק והזכייה.",
    whiteCard: "קלף לבן",
    timesPlayed: "מספר משחקים",
    timesWon: "מספר זכיות",
    noCardsPlayed: "לא שוחקו קלפים",
    noRecordedGames: "טרם נרשמו משחקים.",
    noRecordedRounds: "טרם נרשמו סבבים.",
    noWhiteCardsFound: "לא נמצאו קלפים לבנים.",
    pageOfTotal: "עמוד {page} מתוך {pages} · סך הכול {total}",
    users: "משתמשים",
    uptime: "זמן פעולה",
    memory: "זיכרון",
    hourShort: "{count}ש׳",
    minuteShort: "{count}ד׳",
    administration: "ניהול",
    adminDescription:
      "התחבר/י באמצעות סיסמת הניהול של השרת. כל פעולה נבדקת בשרת.",
    adminSignIn: "כניסת מנהל",
    adminSignInDescription: "יש להזין את סיסמת הניהול של השרת כדי לצפות בלוח.",
    detectedClientIp: "כתובת ה־IP שזוהתה",
    adminPassword: "סיסמת מנהל",
    signIn: "התחברות",
    userServerControls: "בקרות משתמשים ושרת",
    action: "פעולה",
    kickUser: "הוצאת משתמש",
    banUser: "חסימת משתמש",
    userDetails: "פרטי משתמש",
    toggleVerboseLogging: "החלפת רישום מפורט",
    reloadCards: "טען מחדש את הקלפים",
    verboseLoggingEnabled: "רישום מפורט מופעל",
    runAction: "הרץ פעולה",
    serverAnnouncement: "הודעת שרת",
    broadcastEveryone: "שידור לכל המשתמשים",
    adminActionCompleted: "פעולת הניהול הושלמה.",
    announcementSent: "ההודעה נשלחה.",
    customDeckValidated: "{name} אומתה ונוספה לרשימת חבילות הקלפים.",
    skipToContent: "דלג לתוכן",
    primaryNavigation: "ניווט ראשי",
    brand: "Pretty Horrible People",
    brandLogoAlt: "העמוד הראשי של ביטול תורה",
    connecting: "מתחבר…",
    connected: "מחובר",
    reconnecting: "מתחבר מחדש…",
    close: "סגור",
    yes: "כן",
    no: "לא",
    default: "ברירת מחדל",
    unknown: "לא ידוע",
    someone: "מישהו",
    server: "שרת",
    gamePageTitle: "משחק · Pretty Horrible People",
    gameNumber: "משחק מס׳",
    hostedBy: "מארח/ת:",
    loadingGameStatus: "טוען את מצב המשחק…",
    activityStartWhenReady: "אפשר להתחיל את המשחק כשכולם מוכנים.",
    activityWaitingForHost: "ממתינים ש-{nickname} יתחיל/תתחיל את המשחק…",
    activityJudgeWaitingForPlayers:
      "את/ה השופט/ת. ממתינים שהשחקנים יבחרו את הקלפים שלהם.",
    activityPlayersChoosing: "השחקנים בוחרים את הקלפים שלהם.",
    activityWaitingForOtherPlayers: "הקלפים שלך שוחקו. ממתינים לשחקנים האחרים…",
    activityChooseCards: "את/ה בוחר/ת קלפים למשחק.",
    activityWaitingForNextRound: "ממתינים לסיבוב הבא…",
    waitingForRoundToFinish: "ממתינים לסיום הסיבוב...",
    activityYouJudging: "את/ה שופט/ת כעת.",
    activityJudgeJudging: "{nickname} שופט/ת כעת.",
    activityWaitingForJudge: "ממתינים שהשופט/ת יבחר/תבחר מנצח/ת…",
    activityYouWonWaiting: "ניצחת בסיבוב. ממתינים לסיבוב הבא…",
    activityPlayerWonWaiting: "{nickname} ניצח/ה בסיבוב. ממתינים לסיבוב הבא…",
    activityPlayerWonGame: "{nickname} ניצח/ה בסיבוב ובמשחק!",
    activityRoundOverWaiting: "הסיבוב הסתיים. ממתינים לסיבוב הבא…",
    startGame: "התחל משחק",
    stopGame: "עצור משחק",
    leaveGame: "עזוב משחק",
    chatAndScores: "צ׳אט ותוצאות",
    gamePanel: "לוח המשחק",
    round: "סיבוב {round}",
    prompt: "שאלה",
    playedAnswers: "תשובות ששוחקו",
    judgeChoosePlayedAnswer: "בחרו תשובה למטה כדי לבחור את המנצח/ת.",
    yourHand: "הקלפים שלך",
    playSelected: "שחק נבחרים",
    gameOptions: "אפשרויות משחק",
    playerLimit: "מספר שחקנים",
    spectatorLimit: "מספר צופים",
    scoreGoal: "יעד ניקוד",
    blankCards: "קלפים לבנים ריקים",
    timerMultiplier: "מכפיל טיימר",
    blankCardsHint: "קלפים ריקים מאפשרים לשחקנים לשלוח תשובות מותאמות אישית.",
    blankCardsHintLabel: "מידע על קלפים ריקים",
    timerMultiplierHint: "1x שווה ל־60 שניות לסיבוב.",
    timerMultiplierHintLabel: "מידע על מכפיל הטיימר",
    passwordHint: "השאירו ריק כדי לאפשר לכולם להצטרף.",
    passwordHintLabel: "מידע על סיסמת המשחק",
    allowMidGameJoin: "אפשר לשחקנים להצטרף במהלך המשחק",
    unlimited: "ללא הגבלה",
    hostCanEditOptions: "רק המארח/ת יכול/ה לשנות אפשרויות אלה.",
    gameCardSets: "חבילות הקלפים במשחק",
    hostCanEditCardSets: "רק המארח/ת יכול/ה להוסיף או להסיר חבילות קלפים.",
    builtInDeckId: "מזהה חבילה מובנית",
    cardSetId: "מזהה חבילת קלפים",
    coreCardSet: "חבילת קלפים בסיסית",
    selectCoreCardSet: "בחר חבילת קלפים בסיסית",
    noCoreCardSetsAvailable: "כל חבילות הקלפים הבסיסיות נוספו",
    addSet: "הוסף חבילה",
    presetCardSet: "חבילה מוכנה",
    selectPresetCardSet: "בחר חבילה מוכנה",
    loadPreset: "טען חבילה",
    customDeckSource: "מקור חבילה מותאמת אישית",
    deckJsonUrlTab: "כתובת JSON",
    deckJsonUrl: "כתובת JSON של חבילה",
    pasteDeckJsonTab: "הדבק JSON",
    pasteDeckJson: "הדבק JSON של חבילה",
    crcastCodeTab: "CrCast",
    crcastCode: "קוד CrCast",
    manyDecksCodeTab: "ManyDecks",
    manyDecksCode: "קוד ManyDecks",
    validateAndAdd: "אמת והוסף",
    scoreboard: "לוח תוצאות",
    playerScoresTable: "טבלת ניקוד שחקנים",
    playersAndScores: "שחקנים וניקוד",
    player: "שחקן/ית",
    score: "ניקוד",
    status: "מצב",
    spectatorLabel: "צופים",
    gameChat: "צ׳אט משחק",
    message: "הודעה",
    send: "שלח",
    quickReactions: "תגובות מהירות",
    reactionWave: "נפנוף",
    reactionLaugh: "צחוק",
    reactionHeart: "לב",
    reactionHeartEyes: "עיניים של לבבות",
    reactionShocked: "הלם",
    reactionSad: "בכי",
    writeYourAnswer: "כתוב/י תשובה",
    cardText: "טקסט הקלף",
    play: "שחק",
    registerToContinue: "הירשם/י כדי להמשיך",
    nickname: "כינוי",
    identificationCodeOptional: "קוד זיהוי (אופציונלי)",
    continue: "המשך",
    host: "מארח/ת",
    waiting: "ממתין/ה",
    judge: "שופט/ת",
    judging: "שופט/ת",
    playing: "משחק/ת",
    winner: "מנצח/ת",
    winningAnswer: "התשובה הזוכה",
    spectator: "צופה/ת",
    waitingForRound: "ממתינים לתחילת הסיבוב…",
    noAnswersSubmitted: "עדיין לא הוגשו תשובות.",
    playedWaiting: "הקלפים שלך שוחקו. ממתינים לשחקנים האחרים…",
    chooseOneCard: "בחר/י קלף למשחק.",
    chooseCardsInOrder: "בחר/י {count} קלפים לפי סדר המשחק.",
    selectCardLimit: "אפשר לבחור לכל היותר {count} קלפים.",
    noCardSetsSelected: "לא נבחרו חבילות קלפים.",
    remove: "הסר",
    secondsShort: "{count} שנ׳",
    gameOptionsUpdated: "אפשרויות המשחק עודכנו.",
    customDeck: "חבילה מותאמת",
    deckAdded: "{name} נוספה.",
    hurryUp: "מהר/י—התור שלך עומד להסתיים!",
    removedForInactivity: "הוסרת מהמשחק עקב חוסר פעילות.",
    judgeLeft: "השופט/ת עזב/ה; הסיבוב בוטל.",
    judgeSkipped: "השופט/ת הלא פעיל/ה דולג/ה.",
    playerSkipped: "{nickname} דולג/ה.",
    playerRemovedIdle: "{nickname} הוסר/ה עקב חוסר פעילות.",
    whiteDeckReshuffled: "חבילת הקלפים הלבנים עורבבה מחדש.",
    blackDeckReshuffled: "חבילת הקלפים השחורים עורבבה מחדש.",
    aPlayer: "שחקן/ית",
    pick: "בחר/י {count}",
    draw: "שלוף/י {count}",
    selectPresetRequired: "בחר/י חבילה מוכנה.",
    enterDeckSource: "הזן/י כתובת או הדבק/י JSON של חבילה.",
    invalidGameUrl: "כתובת המשחק אינה תקינה.",
    gameDisconnected: "התנתקת: {reason}.",
    banned: "נחסמת: {reason}",
    disconnectSessionReplaced: "כרטיסייה אחרת החליפה את החיבור",
    sessionReplacedTitle: "החיבור נפתח בכרטיסייה אחרת",
    sessionReplacedDescription:
      "כרטיסייה זו נותקה לאחר שכרטיסייה אחרת קיבלה את החיבור. המשיכו באותה כרטיסייה, או רעננו כרטיסייה זו כדי לקבל מחדש את החיבור.",
    reloadThisTab: "רענן כרטיסייה זו",
    disconnectPingTimeout: "פג זמן החיבור",
    disconnectIdleTimeout: "חוסר פעילות",
    disconnectUnknown: "סיבה לא ידועה",
    banReason: "מנהל/ת הסיר/ה אותך",
    errorAccessDenied: "הגישה נדחתה.",
    errorAlreadyStarted: "המשחק כבר התחיל.",
    errorAlreadyStopped: "המשחק כבר נעצר.",
    errorBadOp: "פעולה זו אינה נתמכת.",
    errorBadRequest: "הבקשה אינה תקינה.",
    errorBanned: "הגישה נחסמה.",
    errorCannotJoinAnotherGame: "לא ניתן להצטרף למשחק נוסף.",
    errorCapslock: "כבה/י את Caps Lock ונסה/י שוב.",
    errorCustomSetCannotFind: "לא נמצאה חבילת הקלפים המותאמת אישית.",
    errorDoNotHaveCard: "קלף זה אינו ביד שלך.",
    errorGameFull: "המשחק מלא.",
    errorInvalidCard: "הקלף אינו תקין.",
    errorInvalidGame: "משחק זה אינו קיים עוד.",
    errorInvalidIdCode: "קוד הזיהוי חייב להכיל 8–100 תווים.",
    errorInvalidNick:
      "הכינוי חייב להכיל 3–30 אותיות, ספרות או קווים תחתונים, ואינו יכול להתחיל בספרה.",
    errorMessageTooLong: "ההודעה אינה יכולה להכיל יותר מ-200 תווים.",
    errorNickInUse: "כינוי זה כבר תפוס.",
    errorNoCardSpecified: "לא צוין קלף.",
    errorNotEnoughCards:
      "חבילות הקלפים שנבחרו אינן מכילות מספיק קלפים. נסה/י להוסיף קלפים או להפחית את יעד הניקוד או את מספר השחקנים.",
    errorNotEnoughPlayers: "נדרשים לפחות שלושה שחקנים כדי להתחיל.",
    errorNotGameHost: "רק מארח/ת המשחק יכול/ה לעשות זאת.",
    errorNotInThatGame: "אינך נמצא/ת במשחק זה.",
    errorNotJudge: "רק השופט/ת יכול/ה לבחור מנצח/ת.",
    errorNotRegistered: "יש להירשם לפני שימוש בתכונה זו.",
    errorNotYourTurn: "זה אינו התור שלך.",
    errorPlayedAllCards: "כבר שיחקת את כל הקלפים הנדרשים.",
    errorRepeatMessage: "אין לחזור על אותה הודעה.",
    errorServer: "משהו השתבש. נסה/י שוב.",
    errorSessionExpired: "פג תוקף החיבור. רענן/י את הדף.",
    errorTooFast: "ההודעות נשלחות מהר מדי.",
    errorTooManyGames: "השרת הגיע למגבלת המשחקים.",
    errorTooManyUsers: "השרת הגיע למגבלת המשתמשים.",
    errorWrongPassword: "סיסמת המשחק שגויה.",
    errorInvalidResponse: "השרת החזיר תשובה שאינה תקינה.",
    errorMalformedJson: "השרת החזיר נתונים פגומים.",
    errorSocketReconnecting: "החיבור מתחבר מחדש. נסה/י שוב בעוד רגע.",
    errorRequestTimeout: "הבקשה חרגה מזמן ההמתנה. נסה/י שוב.",
    errorMissingGameId: "השרת לא החזיר מזהה משחק.",
    errorMissingDeckSource: "הזן/י כתובת או הדבק/י JSON של חבילה.",
    errorChooseCardSet: "תחילה יש לבחור חבילת קלפים.",
  },
};

let currentLocale = "en";

function normalizeLocale(locale) {
  const language = String(locale ?? "")
    .toLowerCase()
    .split("-")[0];
  return SUPPORTED_LOCALES.has(language) ? language : "en";
}

export function localizedUrl(value, targetLocale = currentLocale) {
  if (typeof window === "undefined") return value;
  const url = new URL(value, window.location.href);
  if (url.origin !== window.location.origin) return String(value);
  url.searchParams.set("lang", normalizeLocale(targetLocale));
  return `${url.pathname}${url.search}${url.hash}`;
}

function cookieLocale() {
  if (typeof document === "undefined") return null;
  const prefix = `${COOKIE_KEY}=`;
  const match = document.cookie
    .split(";")
    .map((item) => item.trim())
    .find((item) => item.startsWith(prefix));
  return match ? decodeURIComponent(match.slice(prefix.length)) : null;
}

function detectedLocale() {
  if (typeof window === "undefined") return "en";
  const params = new URLSearchParams(window.location.search);
  const requested = params.get("lang");
  if (requested) return normalizeLocale(requested);
  try {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) return normalizeLocale(saved);
  } catch {
    // The cookie fallback remains available when storage is blocked.
  }
  const cookie = cookieLocale();
  if (cookie) return normalizeLocale(cookie);
  return normalizeLocale(navigator.languages?.[0] ?? navigator.language);
}

export function locale() {
  return currentLocale;
}

export function t(key, values = {}) {
  const template =
    translations[currentLocale]?.[key] ?? translations.en[key] ?? key;
  return String(template).replace(/\{(\w+)\}/g, (match, name) =>
    Object.hasOwn(values, name) ? String(values[name]) : match,
  );
}

export function translationKey(message) {
  const language = translations[currentLocale];
  return Object.keys(language).find((key) => language[key] === message) ?? null;
}

export function applyDocumentTranslations(root = document) {
  const language = translations[currentLocale];
  for (const node of root.querySelectorAll("[data-i18n]")) {
    const value =
      language[node.dataset.i18n] ?? translations.en[node.dataset.i18n];
    if (value !== undefined) node.textContent = value;
  }
  for (const [attribute, selector, values] of [
    ["value", "[data-i18n-value]", "i18nValue"],
    ["placeholder", "[data-i18n-placeholder]", "i18nPlaceholder"],
    ["title", "[data-i18n-title]", "i18nTitle"],
    ["aria-label", "[data-i18n-aria]", "i18nAria"],
  ]) {
    for (const node of root.querySelectorAll(selector)) {
      const key = node.dataset[values];
      const value = language[key] ?? translations.en[key];
      if (value !== undefined) node.setAttribute(attribute, value);
    }
  }
  for (const node of root.querySelectorAll("[data-locale-select]")) {
    node.value = currentLocale;
  }
  for (const node of root.querySelectorAll("[data-i18n-dynamic]")) {
    node.textContent = t(node.dataset.i18nDynamic);
  }
  for (const node of root.querySelectorAll("a[href]")) {
    const href = node.getAttribute("href");
    if (
      !href ||
      href.startsWith("#") ||
      href.startsWith("mailto:") ||
      href.startsWith("tel:")
    )
      continue;
    node.setAttribute("href", localizedUrl(node.href));
  }
}

function persistLocale() {
  try {
    localStorage.setItem(STORAGE_KEY, currentLocale);
  } catch {
    // A cookie is still written below.
  }
  if (typeof document !== "undefined") {
    const secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = `${COOKIE_KEY}=${encodeURIComponent(currentLocale)}; Max-Age=31536000; Path=/; SameSite=Lax${secure}`;
  }
}

export function setLocale(nextLocale, { persist = true } = {}) {
  currentLocale = normalizeLocale(nextLocale);
  if (typeof document !== "undefined") {
    document.documentElement.lang = currentLocale;
    document.documentElement.dir = currentLocale === "he" ? "rtl" : "ltr";
    applyDocumentTranslations();
  }
  if (persist) persistLocale();
  if (typeof window !== "undefined") {
    const nextUrl = localizedUrl(window.location.href);
    const currentUrl = `${window.location.pathname}${window.location.search}${window.location.hash}`;
    if (nextUrl !== currentUrl)
      window.history.replaceState(window.history.state, "", nextUrl);
    window.dispatchEvent(
      new CustomEvent("localechange", { detail: { locale: currentLocale } }),
    );
  }
  return currentLocale;
}

export function initI18n(root = document) {
  setLocale(detectedLocale());
  root.addEventListener("change", (event) => {
    const select = event.target.closest("[data-locale-select]");
    if (select) {
      setLocale(select.value);
      return;
    }
  });
  root.addEventListener("click", (event) => {
    const link = event.target.closest("a[href]");
    if (link && !link.getAttribute("href").startsWith("#")) {
      link.setAttribute("href", localizedUrl(link.href));
    }
  });
  return currentLocale;
}

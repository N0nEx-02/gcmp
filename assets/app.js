"use strict";

const gameCreatorsLoginUrl = "https://vmt.tail7e5fd1.ts.net/gcmp/login.php";
const gameCreatorsRegisterUrl = "https://vmt.tail7e5fd1.ts.net/gcmp/register.php";
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? "";

async function apiRequest(action, options = {}) {
  const separator = action.indexOf("&");
  const actionName = separator < 0 ? action : action.slice(0, separator);
  const extraQuery = separator < 0 ? "" : `&${action.slice(separator + 1)}`;
  const response = await fetch(`api/index.php?action=${encodeURIComponent(actionName)}${extraQuery}`, {
    credentials: "same-origin",
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body && !(options.body instanceof FormData) ? { "Content-Type": "application/json" } : {}),
      ...(options.method && options.method !== "GET" ? { "X-CSRF-Token": csrfToken } : {}),
      ...options.headers,
    },
  });
  let payload;
  try {
    payload = await response.json();
  } catch {
    throw new Error("The server returned an invalid response.");
  }
  if (!response.ok) throw new Error(payload.error || "The request could not be completed.");
  return payload;
}

async function loadSubmitForm() {
  const form = document.querySelector("[data-game-form]");
  if (!form) return;
  const id = new URLSearchParams(location.search).get("id");
  if (!id) return;
  try {
    const result = await apiRequest(`game-edit&id=${encodeURIComponent(id)}`);
    Object.entries(result.game).forEach(([name, value]) => {
      const input = form.elements.namedItem(name);
      if (input) input.value = value ?? "";
    });
  } catch (error) {
    const status = document.querySelector("[data-game-edit-status]");
    if (status) status.textContent = error.message;
    form.hidden = true;
  }
}

function makeElement(tag, className, text) {
  const element = document.createElement(tag);
  if (className) element.className = className;
  if (text !== undefined) element.textContent = text;
  return element;
}

function renderGameCards(container, games) {
  container.replaceChildren();
  if (!games.length) {
    container.append(makeElement("p", "empty-state", "No games found yet. Try another search or check back soon."));
    return;
  }

  games.forEach((game) => {
    const card = makeElement("article", "game-card");
    const link = document.createElement("a");
    link.href = `game.php?id=${encodeURIComponent(game.id)}`;
    link.className = "game-cover";
    link.setAttribute("aria-label", `View ${game.title}`);
    if (game.cover_url) {
      const image = document.createElement("img");
      image.src = game.cover_url;
      image.alt = "";
      image.loading = "lazy";
      link.append(image);
    } else {
      link.textContent = game.title;
    }
    const body = makeElement("div", "game-card-body");
    const title = makeElement("h2");
    const titleLink = document.createElement("a");
    titleLink.href = link.href;
    titleLink.textContent = game.title;
    title.append(titleLink);
    const creator = document.createElement("a");
    creator.className = "game-creator";
    creator.href = `creator.php?username=${encodeURIComponent(game.creator_username)}`;
    creator.textContent = `by ${game.creator_username} · ${game.category}`;
    const meta = makeElement("div", "game-card-meta");
    meta.append(
      makeElement("span", "", game.average_rating ? `★ ${Number(game.average_rating).toFixed(1)}` : "New"),
      makeElement("span", "", `${Number(game.review_count)} reviews`)
    );
    body.append(title, creator, meta);
    card.append(link, body);
    container.append(card);
  });
}

async function loadGames() {
  const container = document.querySelector("[data-game-list]");
  if (!container) return;
  const status = document.querySelector("[data-list-status]");
  const search = document.querySelector("[name='q']");
  const category = document.querySelector("[name='category']");
  let requestId = 0;
  const refresh = async () => {
    const currentRequest = ++requestId;
    const query = new URLSearchParams();
    if (search?.value.trim()) query.set("q", search.value.trim());
    if (category?.value) query.set("category", category.value);
    if (status) status.textContent = "Loading games…";
    try {
      const payload = await apiRequest(`games&${query.toString()}`);
      if (currentRequest !== requestId) return;
      renderGameCards(container, payload.games || []);
      if (status) status.textContent = `${payload.games.length} games`;
    } catch (error) {
      if (currentRequest !== requestId) return;
      if (status) status.textContent = error.message;
      container.replaceChildren(makeElement("p", "empty-state", "Games could not be loaded. Check the API and database setup."));
    }
  };
  search?.addEventListener("input", refresh);
  category?.addEventListener("change", refresh);
  refresh();
}

function formatForumDate(value) {
  const date = new Date(String(value).replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? "Date unavailable" : date.toLocaleString();
}

function forumModerationForm(type, id, status, label) {
  const form = document.createElement("form");
  form.className = "inline-form";
  form.dataset.apiForm = "forum-moderate";
  form.dataset.refresh = "true";
  form.append(
    hiddenInput("content_type", type),
    hiddenInput("content_id", id),
    hiddenInput("status", status),
    submitButton(label),
    formMessage()
  );
  return form;
}

function forumLockForm(thread) {
  const form = document.createElement("form");
  form.className = "inline-form";
  form.dataset.apiForm = "forum-lock";
  form.dataset.refresh = "true";
  form.append(
    hiddenInput("thread_id", thread.id),
    hiddenInput("is_locked", Number(thread.is_locked) ? "0" : "1"),
    submitButton(Number(thread.is_locked) ? "Unlock discussion" : "Lock discussion"),
    formMessage()
  );
  return form;
}

async function loadForumList() {
  const page = document.querySelector("[data-forum-list]");
  if (!page) return;
  const search = document.querySelector("[data-forum-search]");
  const category = document.querySelector("[data-forum-category]");
  let requestId = 0;
  const refresh = async () => {
    const currentRequest = ++requestId;
    const filters = new URLSearchParams();
    if (search?.value.trim()) filters.set("q", search.value.trim());
    if (category?.value) filters.set("category", category.value);
    page.replaceChildren(makeElement("p", "empty-state", "Loading discussions…"));
    try {
      const result = await apiRequest(`forum-threads&${filters.toString()}`);
      if (currentRequest !== requestId) return;
      page.replaceChildren();
      const isAdmin = result.viewer?.role === "admin";
      if (!result.threads.length) {
        page.append(makeElement("p", "empty-state", "No discussions yet. Start the first one!"));
        return;
      }
      result.threads.forEach((thread) => {
        const panel = makeElement("article", "panel forum-topic stack");
        const header = makeElement("div", "forum-topic-header");
        const title = document.createElement("a");
        title.className = "forum-topic-link";
        title.href = `thread.php?id=${encodeURIComponent(thread.id)}`;
        title.textContent = thread.title;
        header.append(title, makeElement("span", "pill", thread.category));
        if (thread.status === "hidden") header.append(makeElement("span", "pill hidden", "Hidden"));
        if (Number(thread.is_locked)) header.append(makeElement("span", "pill", "Locked"));
        panel.append(header);
        const replies = Number(thread.reply_count);
        const lastActivity = thread.latest_reply_at || thread.created_at;
        panel.append(makeElement(
          "p",
          "list-meta",
          `Started by ${thread.author} · ${replies} ${replies === 1 ? "reply" : "replies"} · ${formatForumDate(lastActivity)}`
        ));
        if (isAdmin) {
          const actions = makeElement("div", "forum-actions");
          actions.append(forumModerationForm(
            "thread",
            thread.id,
            thread.status === "visible" ? "hidden" : "visible",
            thread.status === "visible" ? "Hide" : "Restore"
          ));
          actions.append(forumLockForm(thread));
          panel.append(actions);
        }
        page.append(panel);
      });
      bindApiForms(page);
    } catch (error) {
      if (currentRequest !== requestId) return;
      page.replaceChildren(makeElement("p", "empty-state", error.message));
    }
  };
  search?.addEventListener("input", refresh);
  category?.addEventListener("change", refresh);
  refresh();
}

async function loadForumThread() {
  const page = document.querySelector("[data-forum-thread]");
  if (!page) return;
  const id = new URLSearchParams(location.search).get("id");
  if (!id) {
    page.replaceChildren(makeElement("p", "empty-state", "Choose a discussion to read."));
    return;
  }
  try {
    const result = await apiRequest(`forum-thread&id=${encodeURIComponent(id)}`);
    const thread = result.thread;
    const isAdmin = result.viewer?.role === "admin";
    page.replaceChildren();
    const article = makeElement("article", "panel forum-post stack");
    const heading = makeElement("div", "forum-topic-header");
    heading.append(
      makeElement("h1", "forum-post-title", thread.title),
      makeElement("span", "pill", thread.category)
    );
    if (thread.status === "hidden") heading.append(makeElement("span", "pill hidden", "Hidden"));
    if (Number(thread.is_locked)) heading.append(makeElement("span", "pill", "Locked"));
    article.append(heading);
    article.append(makeElement("p", "list-meta", `Posted by ${thread.author} · ${formatForumDate(thread.created_at)}`));
    article.append(makeElement("div", "forum-body", thread.body));
    if (isAdmin) {
      const actions = makeElement("div", "forum-actions");
      actions.append(forumModerationForm(
        "thread",
        thread.id,
        thread.status === "visible" ? "hidden" : "visible",
        thread.status === "visible" ? "Hide discussion" : "Restore discussion"
      ));
      actions.append(forumLockForm(thread));
      article.append(actions);
    }
    page.append(article);

    page.append(makeElement("h2", "section-title", `Replies (${result.replies.length})`));
    if (!result.replies.length) {
      page.append(makeElement("p", "empty-state", "No replies yet. Be the first to respond."));
    }
    result.replies.forEach((reply) => {
      const panel = makeElement("article", "panel forum-post stack");
      const header = makeElement("div", "forum-topic-header");
      header.append(
        makeElement("h3", "forum-reply-author", reply.author),
        makeElement("span", "list-meta", formatForumDate(reply.created_at))
      );
      if (reply.status === "hidden") header.append(makeElement("span", "pill hidden", "Hidden"));
      panel.append(header, makeElement("div", "forum-body", reply.body));
      if (isAdmin) {
        panel.append(forumModerationForm(
          "reply",
          reply.id,
          reply.status === "visible" ? "hidden" : "visible",
          reply.status === "visible" ? "Hide reply" : "Restore reply"
        ));
      }
      page.append(panel);
    });

    if (result.viewer && thread.status === "visible" && (!Number(thread.is_locked) || isAdmin)) {
      const form = document.createElement("form");
      form.className = "panel form-grid";
      form.dataset.apiForm = "forum-reply";
      form.dataset.refresh = "true";
      form.append(makeElement("h2", "section-title", "Write a reply"));
      form.append(hiddenInput("thread_id", thread.id));
      form.append(textareaField("body", "Your reply", 10000));
      form.append(submitButton("Post reply"), formMessage());
      page.append(form);
    } else if (!result.viewer) {
      const panel = makeElement("section", "panel stack");
      panel.append(makeElement("h2", "section-title", "Join the conversation"));
      const login = document.createElement("a");
      login.className = "primary-button";
      login.href = gameCreatorsLoginUrl;
      login.target = "_blank";
      login.rel = "noopener noreferrer";
      login.textContent = "Log in to reply";
      panel.append(login);
      page.append(panel);
    } else if (Number(thread.is_locked)) {
      page.append(makeElement("p", "status-banner", "This discussion is locked."));
    }
    bindApiForms(page);
  } catch (error) {
    page.replaceChildren(makeElement("p", "empty-state", error.message));
  }
}

async function loadGameDetails() {
  const page = document.querySelector("[data-game-detail]");
  if (!page) return;
  const id = new URLSearchParams(location.search).get("id");
  if (!id) {
    page.textContent = "Choose a game to view its page.";
    return;
  }
  try {
    const payload = await apiRequest(`game&id=${encodeURIComponent(id)}`);
    const game = payload.game;
    page.replaceChildren();
    const heading = makeElement("div", "page-heading");
    const creatorLink = document.createElement("a");
    creatorLink.href = `creator.php?username=${encodeURIComponent(game.creator_username)}`;
    creatorLink.textContent = `by ${game.creator_username}`;
    heading.append(makeElement("h1", "", game.title), creatorLink, makeElement("span", "pill", game.category));
    const detail = makeElement("div", "details-grid");
    const main = makeElement("div", "stack");
    const hero = makeElement("div", "game-hero");
    if (game.cover_url) {
      const image = document.createElement("img");
      image.src = game.cover_url;
      image.alt = `${game.title} cover`;
      hero.append(image);
    } else {
      hero.textContent = game.title;
    }
    const description = makeElement("section", "panel");
    description.append(makeElement("h2", "section-title", "About this game"), makeElement("p", "", game.description));
    const play = document.createElement("a");
    play.className = "primary-button";
    play.href = game.game_url;
    play.target = "_blank";
    play.rel = "noopener noreferrer";
    play.textContent = "Play game";
    const playPanel = makeElement("div", "panel");
    const actions = makeElement("div", "game-actions");
    actions.append(play);
    if (game.custom_url) {
      const custom = document.createElement("a");
      custom.className = "button";
      custom.href = game.custom_url;
      custom.target = "_blank";
      custom.rel = "noopener noreferrer";
      custom.textContent = game.custom_label || "Visit link";
      actions.append(custom);
    }
    if (payload.viewer && (game.download_url || game.download_path)) {
      const download = document.createElement("a");
      download.className = "button";
      download.href = game.download_url || `api/download.php?id=${encodeURIComponent(game.id)}`;
      if (!game.download_url) download.download = "";
      else {
        download.target = "_blank";
        download.rel = "noopener noreferrer";
      }
      download.textContent = "Download";
      actions.append(download);
    }
    playPanel.append(makeElement("span", "pill", game.category), actions, makeElement("p", "", game.average_rating ? `★ ${Number(game.average_rating).toFixed(1)} · ${game.review_count} reviews` : "Be the first to review this game."));
    if (payload.viewer) playPanel.append(reportForm("game", game.id));

    const reviewPanel = makeElement("section", "panel stack");
    reviewPanel.append(makeElement("h2", "section-title", "Reviews"));
    if (payload.reviews?.length) {
      payload.reviews.forEach((review) => {
        const row = makeElement("article", "list-row");
        row.append(makeElement("h3", "", `${review.username} · ${"★".repeat(Number(review.rating))}`));
        row.append(makeElement("p", "", review.body || "No written review."));
        if (payload.viewer) row.append(reportForm("review", review.id));
        reviewPanel.append(row);
      });
    } else {
      reviewPanel.append(makeElement("p", "list-meta", "No reviews yet."));
    }
    const commentPanel = makeElement("section", "panel stack");
    commentPanel.append(makeElement("h2", "section-title", "Discussion"));
    if (payload.comments?.length) {
      payload.comments.forEach((comment) => {
        const row = makeElement("article", "list-row");
        row.append(makeElement("h3", "", comment.username), makeElement("p", "", comment.body));
        if (payload.viewer) row.append(reportForm("comment", comment.id));
        commentPanel.append(row);
      });
    } else {
      commentPanel.append(makeElement("p", "list-meta", "Start the conversation."));
    }
    main.append(hero, description, reviewPanel, commentPanel);
    detail.append(main, makeElement("aside", "stack"));
    detail.lastElementChild.append(playPanel);
    if (!payload.viewer) {
      const signInPanel = makeElement("section", "panel");
      signInPanel.append(makeElement("h2", "section-title", "Join the conversation"));
      signInPanel.append(makeElement("p", "", "Sign in to save this game, leave a review, or join the discussion."));
      const signIn = document.createElement("a");
      signIn.className = "primary-button";
      signIn.href = gameCreatorsLoginUrl;
      signIn.target = "_blank";
      signIn.rel = "noopener noreferrer";
      signIn.textContent = "Log in";
      const signUp = document.createElement("a");
      signUp.className = "text-link";
      signUp.href = gameCreatorsRegisterUrl;
      signUp.target = "_blank";
      signUp.rel = "noopener noreferrer";
      signUp.textContent = "Create an account";
      signInPanel.append(signIn, signUp);
      detail.lastElementChild.append(signInPanel);
    }

    if (payload.viewer) {
      const reviewForm = document.createElement("form");
      reviewForm.className = "panel form-grid";
      reviewForm.dataset.apiForm = "review";
      reviewForm.dataset.refresh = "true";
      reviewForm.append(makeElement("h2", "section-title", "Leave a review"));
      reviewForm.append(hiddenInput("game_id", game.id));
      const rating = selectField("rating", "Your rating", [["5","★★★★★"],["4","★★★★"],["3","★★★"],["2","★★"],["1","★"]]);
      reviewForm.append(rating);
      reviewForm.append(textareaField("body", "Review (optional)", 1000));
      reviewForm.append(submitButton("Post review"), formMessage());
      main.append(reviewForm);

      const commentForm = document.createElement("form");
      commentForm.className = "panel form-grid";
      commentForm.dataset.apiForm = "comment";
      commentForm.dataset.refresh = "true";
      commentForm.append(makeElement("h2", "section-title", "Add to the discussion"));
      commentForm.append(hiddenInput("game_id", game.id), textareaField("body", "Your comment", 2000));
      commentForm.append(submitButton("Post comment"), formMessage());
      main.append(commentForm);

      const favoriteForm = document.createElement("form");
      favoriteForm.dataset.apiForm = "favorite";
      favoriteForm.dataset.refresh = "true";
      favoriteForm.className = "inline-form";
      favoriteForm.append(hiddenInput("game_id", game.id), submitButton(payload.is_favorite ? "Remove favorite" : "Add to favorites"), formMessage());
      playPanel.append(favoriteForm);
      bindApiForms(page);
    }
    page.append(heading, detail);
  } catch (error) {
    page.replaceChildren(makeElement("p", "empty-state", error.message));
  }
}

function hiddenInput(name, value) {
  const input = document.createElement("input");
  input.type = "hidden";
  input.name = name;
  input.value = value;
  return input;
}

function field(name, label, type, maxLength, required = false) {
  const wrapper = makeElement("label", "field");
  wrapper.append(makeElement("span", "", label));
  const input = document.createElement(type === "textarea" ? "textarea" : "input");
  if (type !== "textarea") input.type = type;
  input.name = name;
  if (maxLength) input.maxLength = maxLength;
  input.required = required;
  wrapper.append(input);
  return wrapper;
}

function textareaField(name, label, maxLength) {
  return field(name, label, "textarea", maxLength, false);
}

function selectField(name, label, options) {
  const wrapper = makeElement("label", "field");
  wrapper.append(makeElement("span", "", label));
  const select = document.createElement("select");
  select.name = name;
  options.forEach(([value, text]) => {
    const option = document.createElement("option");
    option.value = value;
    option.textContent = text;
    select.append(option);
  });
  wrapper.append(select);
  return wrapper;
}

function submitButton(text) {
  const button = document.createElement("button");
  button.type = "submit";
  button.className = "primary-button";
  button.textContent = text;
  return button;
}

function formMessage() {
  return makeElement("p", "form-message");
}

function reportForm(type, id) {
  const form = document.createElement("form");
  form.className = "inline-form report-form";
  form.dataset.apiForm = "report";
  form.dataset.removeOnSuccess = "true";
  form.append(hiddenInput("target_type", type), hiddenInput("target_id", id));
  form.append(field("reason", "Report reason", "text", 1000, true), submitButton("Report"), formMessage());
  return form;
}

function bindApiForms(root = document) {
  root.querySelectorAll("form[data-api-form]:not([data-bound])").forEach((form) => {
    form.dataset.bound = "true";
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      const message = form.querySelector(".form-message");
      if (message) {
        message.textContent = "";
        message.classList.remove("success");
      }
      const data = form.enctype === "multipart/form-data"
        ? new FormData(form)
        : Object.fromEntries(new FormData(form));
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
      try {
        const result = await apiRequest(form.dataset.apiForm, {
          method: "POST",
          body: data instanceof FormData ? data : JSON.stringify(data),
        });
        if (message) {
          message.textContent = result.message || "Done.";
          message.classList.add("success");
        }
        if (form.dataset.redirect) {
          location.href = form.dataset.redirect;
          return;
        }
        if (form.dataset.refresh === "true") {
          setTimeout(() => location.reload(), 500);
          return;
        }
        if (form.dataset.removeOnSuccess === "true") form.remove();
      } catch (error) {
        if (message) message.textContent = error.message;
      }
    });
  });
}

async function loadCreator() {
  const page = document.querySelector("[data-creator-page]");
  if (!page) return;
  const username = new URLSearchParams(location.search).get("username");
  if (!username) {
    page.textContent = "Choose a creator to view their page.";
    return;
  }
  try {
    const result = await apiRequest(`creator&username=${encodeURIComponent(username)}`);
    const creator = result.creator;
    page.replaceChildren();
    const heading = makeElement("section", "page-heading profile-heading");
    if (creator.profile_image_path) {
      const avatar = document.createElement("img");
      avatar.className = "profile-avatar";
      avatar.src = creator.profile_image_path;
      avatar.alt = `${creator.username} profile photo`;
      avatar.loading = "lazy";
      heading.append(avatar);
    }
    const identity = makeElement("div");
    identity.append(makeElement("h1", "", creator.username), makeElement("p", "", creator.bio || "An indie creator on GameCreators."));
    page.append(heading);
    heading.append(identity);
    const profileLinks = makeElement("div", "profile-links");
    [
      [creator.website_url, "Website"],
      [creator.social_url, "Social media"],
    ].forEach(([url, label]) => {
      if (!url) return;
      const link = document.createElement("a");
      link.className = "button";
      link.href = url;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = label;
      profileLinks.append(link);
    });
    if (result.viewer && Number(result.viewer.id) !== Number(creator.id)) {
      const follow = document.createElement("form");
      follow.className = "inline-form";
      follow.dataset.apiForm = "follow";
      follow.dataset.refresh = "true";
      follow.append(hiddenInput("creator_id", creator.id), submitButton(result.is_following ? "Unfollow" : "Follow"), formMessage());
      page.append(follow);
    } else if (!result.viewer) {
      const signUp = document.createElement("a");
      signUp.className = "primary-button";
      signUp.href = gameCreatorsRegisterUrl;
      signUp.target = "_blank";
      signUp.rel = "noopener noreferrer";
      signUp.textContent = "Join to follow this creator";
      profileLinks.append(signUp);
    }
    if (profileLinks.childElementCount) heading.append(profileLinks);
    const grid = makeElement("div", "game-grid");
    renderGameCards(grid, result.games || []);
    page.append(grid);
    bindApiForms(page);
  } catch (error) {
    page.replaceChildren(makeElement("p", "empty-state", error.message));
  }
}

async function loadDashboard() {
  const page = document.querySelector("[data-dashboard]");
  if (!page) return;
  try {
    const result = await apiRequest("dashboard");
    page.replaceChildren();
    const heading = makeElement("section", "page-heading");
    heading.append(makeElement("h1", "", `Welcome, ${result.user.username}`), makeElement("p", "", "Manage your games, favorites, and the creators you follow."));
    page.append(heading);
    const profileForm = document.createElement("form");
    profileForm.className = "panel form-grid";
    profileForm.enctype = "multipart/form-data";
    profileForm.dataset.apiForm = "profile-save";
    profileForm.dataset.refresh = "true";
    profileForm.append(makeElement("h2", "section-title", "Creator profile"));
    if (result.user.profile_image_path) {
      const photoPreview = document.createElement("img");
      photoPreview.className = "profile-form-photo";
      photoPreview.src = result.user.profile_image_path;
      photoPreview.alt = "Current profile photo";
      profileForm.append(photoPreview);
    }
    const photoField = field("profile_image", "Profile photo", "file", 0);
    photoField.querySelector("input").accept = "image/jpeg,image/png,image/gif,image/webp";
    photoField.append(makeElement("span", "field-hint", "JPG, PNG, GIF, or WebP; maximum 5 MB. Uploading a new photo replaces the current one."));
    profileForm.append(photoField);
    profileForm.append(textareaField("bio", "Short bio", 1000));
    profileForm.elements.namedItem("bio").value = result.user.bio || "";
    const websiteField = field("website_url", "Website URL", "url", 2048);
    websiteField.querySelector("input").placeholder = "https://example.com";
    websiteField.append(makeElement("span", "field-hint", "Use a secure HTTPS link."));
    profileForm.append(websiteField);
    profileForm.elements.namedItem("website_url").value = result.user.website_url || "";
    const socialField = field("social_url", "Social media URL", "url", 2048);
    socialField.querySelector("input").placeholder = "https://social.example/your-profile";
    socialField.append(makeElement("span", "field-hint", "Add one social profile link using HTTPS."));
    profileForm.append(socialField);
    profileForm.elements.namedItem("social_url").value = result.user.social_url || "";
    profileForm.append(submitButton("Save profile"), formMessage());
    page.append(profileForm);
    page.append(makeElement("h2", "section-title", "Your games"));
    const ownGames = makeElement("div", "stack");
    result.games.forEach((game) => {
      const row = makeElement("article", "panel list-row");
      const header = makeElement("div", "section-heading");
      header.append(makeElement("h3", "", game.title), makeElement("span", `pill ${game.status}`, game.status));
      row.append(header, makeElement("p", "", game.category), makeElement("p", "list-meta", `Updated ${game.updated_at}`));
      if (game.status !== "published") row.append(makeElement("p", "", game.moderation_note || "Awaiting moderator review."));
      const edit = document.createElement("a");
      edit.href = `submit.php?id=${encodeURIComponent(game.id)}`;
      edit.className = "text-link";
      edit.textContent = "Edit listing";
      row.append(edit);
      ownGames.append(row);
    });
    if (!result.games.length) ownGames.append(makeElement("p", "empty-state", "You haven't submitted a game yet."));
    page.append(ownGames);
    page.append(makeElement("h2", "section-title", "Uploaded files"));
    const uploadedFiles = makeElement("div", "stack");
    const gamesWithUploads = result.games.filter((game) => game.uploaded_file_type);
    gamesWithUploads.forEach((game) => {
      const row = makeElement("article", "panel uploaded-file");
      const details = makeElement("div");
      details.append(
        makeElement("h3", "", game.title),
        makeElement("p", "list-meta", `${game.uploaded_file_type} game file · ${game.status}`)
      );
      const actions = makeElement("div", "game-actions");
      if (game.status === "published") {
        const download = document.createElement("a");
        download.className = "button";
        download.href = `api/download.php?id=${encodeURIComponent(game.id)}`;
        download.textContent = "Download file";
        actions.append(download);
      }
      const edit = document.createElement("a");
      edit.className = "text-link";
      edit.href = `submit.php?id=${encodeURIComponent(game.id)}`;
      edit.textContent = "Edit listing";
      actions.append(edit);
      const removeForm = document.createElement("form");
      removeForm.className = "inline-form";
      removeForm.dataset.apiForm = "game-file-remove";
      removeForm.dataset.refresh = "true";
      removeForm.dataset.confirm = `Remove the uploaded file for "${game.title}"? This cannot be undone.`;
      removeForm.append(
        hiddenInput("game_id", game.id),
        submitButton("Remove file"),
        formMessage()
      );
      removeForm.querySelector("button").classList.add("danger-button");
      actions.append(removeForm);
      row.append(details, actions);
      uploadedFiles.append(row);
    });
    if (!gamesWithUploads.length) {
      uploadedFiles.append(makeElement("p", "empty-state", "You haven't uploaded any game files yet."));
    }
    page.append(uploadedFiles);
    bindApiForms(uploadedFiles);
    page.append(makeElement("h2", "section-title", "Favorites"));
    const favorites = makeElement("div", "game-grid");
    renderGameCards(favorites, result.favorites);
    page.append(favorites);
    page.append(makeElement("h2", "section-title", "Creators you follow"));
    const follows = makeElement("div", "split");
    result.follows.forEach((creator) => {
      const link = document.createElement("a");
      link.className = "panel";
      link.href = `creator.php?username=${encodeURIComponent(creator.username)}`;
      link.textContent = creator.username;
      follows.append(link);
    });
    if (!result.follows.length) follows.append(makeElement("p", "empty-state", "You aren't following any creators yet."));
    page.append(follows);
    bindApiForms(page);
  } catch (error) {
    page.replaceChildren(makeElement("p", "empty-state", error.message));
  }
}

async function loadAdmin() {
  const page = document.querySelector("[data-admin]");
  if (!page) return;
  try {
    const result = await apiRequest("admin");
    page.replaceChildren();
    page.append(makeElement("h1", "section-title", "Pending games"));
    if (!result.games.length) page.append(makeElement("p", "empty-state", "No games are waiting for review."));
    result.games.forEach((game) => {
      const panel = makeElement("article", "panel stack");
      panel.append(makeElement("h2", "section-title", game.title), makeElement("p", "", `${game.creator_username} · ${game.category}`), makeElement("p", "", game.description));
      const play = document.createElement("a");
      play.href = game.game_url;
      play.target = "_blank";
      play.rel = "noopener noreferrer";
      play.textContent = "Open submitted game";
      panel.append(play);
      const actions = game.status === "hidden"
        ? [["published", "Restore"], ["rejected", "Reject"]]
        : [["published", "Approve"], ["rejected", "Reject"]];
      actions.forEach(([status, label]) => {
        const form = document.createElement("form");
        form.className = "inline-form";
        form.dataset.apiForm = "admin-game";
        form.dataset.refresh = "true";
        form.append(hiddenInput("game_id", game.id), hiddenInput("status", status));
        form.append(submitButton(label));
        form.append(formMessage());
        panel.append(form);
      });
      page.append(panel);
    });
    page.append(makeElement("h2", "section-title", "Open reports"));
    if (!result.reports.length) page.append(makeElement("p", "empty-state", "No open reports."));
    result.reports.forEach((report) => {
      const panel = makeElement("article", "panel stack");
      panel.append(makeElement("h3", "", `${report.target_type} #${report.target_id}`), makeElement("p", "", report.reason), makeElement("p", "list-meta", `Reported by ${report.reporter_username}`));
      if (report.target_type === "game") {
        const hide = document.createElement("form");
        hide.className = "inline-form";
        hide.dataset.apiForm = "admin-game";
        hide.dataset.refresh = "true";
        hide.append(hiddenInput("game_id", report.target_id), hiddenInput("status", "hidden"), submitButton("Hide game"), formMessage());
        panel.append(hide);
      } else {
        const hide = document.createElement("form");
        hide.className = "inline-form";
        hide.dataset.apiForm = "admin-content";
        hide.dataset.refresh = "true";
        hide.append(hiddenInput("content_type", report.target_type), hiddenInput("content_id", report.target_id), hiddenInput("status", "hidden"), submitButton("Hide content"), formMessage());
        panel.append(hide);
      }
      ["resolved", "dismissed"].forEach((status) => {
        const form = document.createElement("form");
        form.className = "inline-form";
        form.dataset.apiForm = "admin-report";
        form.dataset.refresh = "true";
        form.append(hiddenInput("report_id", report.id), hiddenInput("status", status), submitButton(status));
        panel.append(form);
      });
      page.append(panel);
    });
    page.append(makeElement("h2", "section-title", "Recent reviews and comments"));
    ["reviews", "comments"].forEach((type) => {
      (result.content[type] || []).forEach((item) => {
        const panel = makeElement("article", "panel list-row");
        panel.append(makeElement("h3", "", `${type.slice(0, -1)} #${item.id} · game #${item.game_id}`));
        panel.append(makeElement("p", "", item.body || `Rating: ${item.rating}`));
        panel.append(makeElement("span", `pill ${item.status}`, item.status));
        const form = document.createElement("form");
        form.className = "inline-form";
        form.dataset.apiForm = "admin-content";
        form.dataset.refresh = "true";
        form.append(
          hiddenInput("content_type", type.slice(0, -1)),
          hiddenInput("content_id", item.id),
          hiddenInput("status", item.status === "visible" ? "hidden" : "visible"),
          submitButton(item.status === "visible" ? "Hide" : "Restore")
        );
        panel.append(form);
        page.append(panel);
      });
    });
    bindApiForms(page);
  } catch (error) {
    page.replaceChildren(makeElement("p", "empty-state", error.message));
  }
}

bindApiForms();
loadGames();
loadForumList();
loadForumThread();
loadGameDetails();
loadCreator();
loadSubmitForm();
loadDashboard();
loadAdmin();

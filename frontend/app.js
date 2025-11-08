const API_BASE = "http://localhost:8000/api";
let token = localStorage.getItem("token");

// DOM Elements
const authSection = document.getElementById("authSection");
const feedSection = document.getElementById("feedSection");
const logoutBtn = document.getElementById("logoutBtn");

const loginBtn = document.getElementById("loginBtn");
const registerBtn = document.getElementById("registerBtn");
const postBtn = document.getElementById("postBtn");

async function register() {
  const username = document.getElementById("username").value;
  const email = document.getElementById("email").value;
  const password = document.getElementById("password").value;

  const res = await fetch(`${API_BASE}/users/register`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ username, email, password }),
  });
  const data = await res.json();
  alert(data.message || data.error);
}

async function login() {
  const username = document.getElementById("username").value;
  const password = document.getElementById("password").value;

  const res = await fetch(`${API_BASE}/users/login`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ username, password }),
  });
  const data = await res.json();
  if (data.token) {
    token = data.token;
    localStorage.setItem("token", token);
    showFeed();
  } else {
    alert(data.error || "Login failed");
  }
}

async function createPost() {
  const caption = document.getElementById("caption").value;
  const imageFile = document.getElementById("imageUpload").files[0];

  const formData = new FormData();
  formData.append("caption", caption);
  if (imageFile) formData.append("image", imageFile);

  const res = await fetch(`${API_BASE}/posts`, {
    method: "POST",
    headers: { Authorization: `Bearer ${token}` },
    body: formData,
  });
  const data = await res.json();
  alert(data.message || data.error);
  loadFeed();
}

async function loadFeed() {
  const res = await fetch(`${API_BASE}/posts`);
  const posts = await res.json();
  const feed = document.getElementById("feed");
  feed.innerHTML = "";

  posts.reverse().forEach(p => {
    const div = document.createElement("div");
    div.classList.add("post");

    div.innerHTML = `
      <div class="info">
        <b>@${p.username}</b> <span>${new Date(p.created_at).toLocaleString()}</span>
        <p>${p.caption || ""}</p>
        ${p.image_url ? `<img src="${API_BASE.replace('/api','')}/public/${p.image_url}" alt="">` : ""}
        <p class="likes" data-post="${p.id}">❤️ ${p.likes_count || 0}</p>
        <div class="comments" id="comments-${p.id}"></div>
        <div class="comment-box">
          <input type="text" id="comment-input-${p.id}" placeholder="Add comment...">
          <button onclick="addComment(${p.id})">Send</button>
        </div>
      </div>
    `;
    feed.appendChild(div);

    div.querySelector(".likes").addEventListener("click", () => toggleLike(p.id));
    loadComments(p.id);
  });
}

async function loadComments(postId) {
  const res = await fetch(`${API_BASE}/comments?post_id=${postId}`);
  const comments = await res.json();
  const cDiv = document.getElementById(`comments-${postId}`);
  cDiv.innerHTML = comments.map(c => `<div class="comment"><b>@${c.username}</b> ${c.comment}</div>`).join("");
}

async function addComment(postId) {
  const input = document.getElementById(`comment-input-${postId}`);
  const text = input.value.trim();
  if (!text) return;
  await fetch(`${API_BASE}/comments`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({ post_id: postId, comment: text }),
  });
  input.value = "";
  loadComments(postId);
}

async function toggleLike(postId) {
  await fetch(`${API_BASE}/likes`, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: JSON.stringify({ post_id: postId }),
  });
  loadFeed();
}

function showFeed() {
  authSection.classList.add("hidden");
  feedSection.classList.remove("hidden");
  logoutBtn.classList.remove("hidden");
  loadFeed();
}

function logout() {
  localStorage.removeItem("token");
  token = null;
  authSection.classList.remove("hidden");
  feedSection.classList.add("hidden");
  logoutBtn.classList.add("hidden");
}

// Event listeners
loginBtn.addEventListener("click", login);
registerBtn.addEventListener("click", register);
postBtn.addEventListener("click", createPost);
logoutBtn.addEventListener("click", logout);

// Auto-login if token exists
if (token) showFeed();

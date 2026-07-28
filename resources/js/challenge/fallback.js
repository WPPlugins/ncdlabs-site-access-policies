(function () {
  const err = document.getElementById("wpapm-err");
  if (err) {
    err.textContent = "Challenge assets are missing. Run npm run build.";
    err.style.display = "block";
  }
})();

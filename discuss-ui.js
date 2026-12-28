// Presentation enhancements; business state stays in the existing Discuss prototype.
const decorateChat = () => {
  const list = document.getElementById('messagesList');
  if (!list) return;
  if (!list.querySelector('.channel-intro')) {
    const channel = state.channels.find(c => c.id === state.activeChannelId);
    const intro = document.createElement('section');
    intro.className = 'channel-intro';
    intro.innerHTML = `<div class="intro-hash">#</div><h1>Chào mừng đến với #${esc(channel.name)}!</h1><p>Đây là nơi bắt đầu cuộc trò chuyện của nhóm.<br>${channel.isPrivate ? 'Kênh riêng tư · Chỉ thành viên được mời có thể xem cuộc trò chuyện.' : 'Kênh công khai · Cùng chia sẻ thông tin với mọi người.'}</p>`;
    list.prepend(intro);
  }
  list.querySelectorAll('.msg-card').forEach(card => {
    const message = state.messages.find(m => 'msg-' + m.id === card.id);
    const user = message && state.users[message.authorId];
    card.dataset.avatar = user ? user.short.slice(0, 2).toUpperCase() : '?';
    card.dataset.hue = message?.authorId === 'huy' ? 'green' : 'blue';
  });
  document.querySelectorAll('.channel-item').forEach(item => {
    item.tabIndex = 0;
    item.setAttribute('role', 'button');
    item.setAttribute('aria-pressed', item.classList.contains('active'));
    item.onkeydown = event => {
      if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); item.click(); }
    };
  });
};
new MutationObserver(decorateChat).observe(document.getElementById('chatMain'), {childList:true});
decorateChat();
document.getElementById('railCreate').onclick = () => document.getElementById('openCreateChannel').click();
document.querySelector('.server-icon.selected').onclick = () => { document.body.classList.toggle('show-channels'); };
document.getElementById('mobileChannels').onclick = () => document.body.classList.toggle('show-channels');
document.getElementById('detailsToggle').onclick = () => {
  if (window.innerWidth <= 1150) document.body.classList.toggle('show-details');
  else document.body.classList.toggle('hide-details');
};
document.getElementById('channelList').addEventListener('click', () => document.body.classList.remove('show-channels'));
document.addEventListener('keydown', event => {
  if (event.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop').forEach(modal => modal.style.display = 'none');
    document.body.classList.remove('show-channels', 'show-details');
    document.getElementById('searchResults').style.display = 'none';
  }
  if ((event.ctrlKey || event.metaKey) && event.key === 'k') {
    event.preventDefault(); document.getElementById('searchInput').focus();
  }
});
document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
  backdrop.setAttribute('role','dialog');
  backdrop.setAttribute('aria-modal','true');
  backdrop.addEventListener('click', event => { if (event.target === backdrop) backdrop.style.display = 'none'; });
});

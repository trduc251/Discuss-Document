@if($status === 'pending')
<form class="review" method="post" action="/modules/discuss/ai/{{ $id }}/review">
    @csrf
    @if($job->thread_root_id)<input type="hidden" name="thread" value="{{ $job->thread_root_id }}">@endif
    <input type="hidden" name="job" value="{{ $job->id }}">
    @if($draft)<input type="hidden" name="draft" value="{{ $draft }}">@endif
    <input name="reason" maxlength="255" placeholder="Ghi chú (tùy chọn)" aria-label="Ghi chú duyệt">
    <button name="decision" value="accepted">Chấp nhận</button>
    <button class="quiet" name="decision" value="rejected">Từ chối</button>
</form>
@else
<p><span class="badge">{{ $status === 'accepted' ? 'Đã chấp nhận' : 'Đã từ chối' }}</span></p>
@endif

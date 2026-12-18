@if ($customer->anonymised_at)<span class="chip">Deleted</span>@elseif ($customer->is_active)<span class="chip bg-teal-50 text-teal-800">Active</span>@else<span class="chip">Deactivated</span>@endif

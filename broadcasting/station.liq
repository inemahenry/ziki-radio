# Private Phase 8 source. Only the PHP CLI worker provides credentials and a plan.
settings.server.telnet.set(false)
settings.server.socket.set(false)
settings.log.stdout.set(true)

root = environment.get("ZIKI_RUNTIME")
plan_file = root ^ "/plan.json"
status_file = root ^ "/status.json"
radio = request.queue(id="ziki", interactive=false, prefetch=2, timeout=4.)
generation = ref("")
cursor = ref(0)
skips = ref(-1)
playing = ref("")
serial = ref(0)
started = ref(0.)
offset = ref(0.)
connected = ref(false)

def changed(m) =
  playing := m["ziki_key"]
  started := time()
  offset := float_of_string(default=0., m["liq_cue_in"])
  serial := serial() + 1
  if connected() and playing() != "" then
    event = {key=playing(), started=started()}
    try
      file.write(atomic=true, temp_dir=root, data=json.stringify(compact=true, event),
                 root ^ "/event-#{generation()}-#{serial()}.json")
    catch _ do
      log("ZIKI: event file unavailable, using playback heartbeat")
    end
  end
end
radio.on_track(synchronous=true, changed)

def public_metadata(m) =
  [("title", m["ziki_title"]), ("artist", m["ziki_artist"])]
end
program = mksafe(metadata.map(update=false, public_metadata, radio))
sink = output.icecast(
  %ffmpeg(format="mp3", %audio(codec="libmp3lame", b="96k")),
  host="127.0.0.1", port=8000, method="put", connection_timeout=10.,
  user=environment.get("ZIKI_SOURCE_USER"), password=environment.get("ZIKI_SOURCE_PASSWORD"),
  mount=environment.get("ZIKI_MOUNT"), name="ZIKI Radio", description="Just tune in.",
  format="audio/mpeg", public=false, register_telnet=false, send_icy_metadata=true,
  encoding="UTF-8", icy_metadata=["song"],
  program
)
sink.on_connect(synchronous=true, fun () -> connected := true)
sink.on_disconnect(synchronous=true, fun () -> connected := false)

def poll() =
  let json.parse (plan : {generation: string, skips: int, stop: bool, cut: bool, tracks: [string], first: string}) =
    file.contents(plan_file)
  if plan.stop then
    shutdown()
  else
    replacing = generation() != plan.generation
    cut = replacing and plan.cut and generation() != "" and playing() != ""
    if replacing then
      radio.set_queue([])
      generation := plan.generation
      cursor := 0
      skips := plan.skips
    end
    n = list.length(plan.tracks)
    attempts = ref(0)
    # Keep resolved requests ready. Never loop indefinitely over a bad library.
    while n > 0 and radio.length() < 4 and attempts() < 6 do
      i = cursor() mod n
      uri = if cursor() == 0 and plan.first != "" then plan.first else list.nth(plan.tracks, i) end
      cursor := cursor() + 1
      attempts := attempts() + 1
      r = request.create(uri)
      if request.resolve(timeout=3., content_type=radio, r) then
        radio.push(r)
      else
        request.destroy(r)
      end
    end
    if cut or plan.skips > skips() then
      skips := plan.skips
      radio.skip()
    end
    def key_of(r) =
      m = request.metadata(r)
      m["ziki_key"]
    end
    next = list.map(key_of, radio.queue())
    key = if null.defined(radio.current()) then playing() else "" end
    state = {generation=generation(), connected=connected(), key=key, serial=serial(),
             started=started(), offset=offset(), skips=skips(), elapsed=radio.elapsed(), upcoming=next, observed=time()}
    file.write(atomic=true, temp_dir=root, data=json.stringify(compact=true, state), status_file)
  end
end

# Catch inside each iteration. A failure escaping the task stops later polls.
# Windows can briefly lock the target of an atomic file replacement.
def poll_safely() =
  try
    poll()
  catch _ do
    log("ZIKI: retrying private plan")
  end
end
thread.run(fast=false, every=0.5, poll_safely)

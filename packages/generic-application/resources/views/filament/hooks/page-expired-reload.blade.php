{{--
    A persistent session/CSRF failure must not turn polling into a reload loop
    (issue #1458). Keep unsaved input, pause polling, and let the user reload
    explicitly. Never replay the failed request or weaken CSRF validation.
--}}
<script>
    document.addEventListener('livewire:init', () => {
        let expired = false

        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status !== 419) return

                preventDefault()

                // Livewire pauses a poll when its directive is removed. This
                // also stops other polling components retrying a stale token.
                document.querySelectorAll('*').forEach(element => {
                    Array.from(element.attributes).forEach(attribute => {
                        if (attribute.name === 'wire:poll' || attribute.name.startsWith('wire:poll.')) {
                            element.removeAttribute(attribute.name)
                        }
                    })
                })

                if (expired) return
                expired = true

                const notice = document.createElement('div')
                notice.id = 'livewire-session-expired'
                notice.setAttribute('role', 'alert')
                notice.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:10000;padding:16px;background:#fff7ed;color:#7c2d12;border-bottom:2px solid #c2410c;display:flex;align-items:center;justify-content:center;gap:16px;flex-wrap:wrap'

                const message = document.createElement('span')
                message.textContent = 'Sesi halaman kedaluwarsa. Salin perubahan yang belum disimpan, lalu muat ulang halaman untuk melanjutkan.'

                const button = document.createElement('button')
                button.setAttribute('type', 'button')
                button.style.cssText = 'padding:8px 16px;background:#9a3412;color:white;border-radius:6px;cursor:pointer'
                button.textContent = 'Muat ulang halaman'
                button.addEventListener('click', () => window.location.reload())

                notice.append(message, button)
                document.body.prepend(notice)
            })
        })
    })
</script>

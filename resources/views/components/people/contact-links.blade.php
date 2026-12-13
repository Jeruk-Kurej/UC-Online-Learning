@props(['person', 'email', 'buttons' => false, 'withLinkedin' => true])

@if ($person->whatsapp_link)
    <x-people.contact-link :href="$person->whatsapp_link" icon="bi-whatsapp" label="WhatsApp" new-tab :button="$buttons">{{ $person->whatsapp }}</x-people.contact-link>
@endif
@if ($buttons || $email)
    <x-people.contact-link :href="'mailto:' . $email" icon="bi-envelope" label="Email" :button="$buttons">{{ $email }}</x-people.contact-link>
@endif
@if ($withLinkedin && $person->linkedin)
    <x-people.contact-link :href="$person->linkedin_url" icon="bi-linkedin" label="LinkedIn" new-tab :button="$buttons">{{ $person->linkedin }}</x-people.contact-link>
@endif

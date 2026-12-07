<?php

it('sends the server\'s home page to the admin portal', function (): void {
    $this->get('/')->assertRedirect('/admin');
});
